<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Settings\Paths;
use App\Setup\SetupState;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Filesystem\Filesystem;

final class ConsoleApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Paths $paths;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $paths = self::getContainer()->get(Paths::class);
        \assert($paths instanceof Paths);
        $this->paths = $paths;
        (new Filesystem())->remove($paths->data);

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    public function testSecurityHeadersAndCsrfCookie(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHasHeader('Content-Security-Policy');
        self::assertResponseHasCookie(CsrfDoubleSubmitSubscriber::COOKIE);
    }

    public function testAdminApiRequiresAuthenticationAndAdminRole(): void
    {
        $this->client->request('GET', '/api/admin/tilesets');
        self::assertResponseStatusCodeSame(401);

        $user = new User('lecteur@example.test'); // sans ROLE_ADMIN
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);
        $this->client->request('GET', '/api/admin/tilesets');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnsafeRequestWithoutCsrfHeaderIsRejected(): void
    {
        $this->client->loginUser($this->admin());
        $this->client->jsonRequest('POST', '/api/admin/tilesets', ['name' => 'X', 'regions' => ['monaco']]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testSetupCreatesFirstAdminOnceWithValidToken(): void
    {
        $setup = self::getContainer()->get(SetupState::class);
        \assert($setup instanceof SetupState);
        $token = $setup->issueToken();
        $payload = ['email' => 'admin@example.test', 'password' => 'Une phrase de passe très longue 42!'];

        $this->post('/api/setup', ['token' => 'mauvais'] + $payload);
        self::assertResponseStatusCodeSame(403);

        $this->post('/api/setup', ['token' => $token] + $payload);
        self::assertResponseStatusCodeSame(201);

        // Connecté d'office, adresse publique relevée, configuration du serveur de tuiles écrite.
        $this->client->request('GET', '/api/admin/settings');
        self::assertResponseIsSuccessful();
        self::assertSame('http://localhost', $this->data()['publicUrl']);
        self::assertFileExists($this->paths->runtime().'/config.json');

        $this->post('/api/setup', ['token' => $token] + $payload);
        self::assertResponseStatusCodeSame(409);
    }

    public function testCatalogKeepsOnlyRegionsFromConfiguredMirror(): void
    {
        $this->client->loginUser($this->admin());
        $this->client->request('GET', '/api/admin/regions');

        self::assertResponseIsSuccessful();
        $items = $this->data()['items'];
        self::assertIsArray($items);
        self::assertSame(['europe', 'monaco', 'france'], array_column($items, 'id'));
    }

    public function testTilesetLifecycle(): void
    {
        $this->client->loginUser($this->admin());

        $this->post('/api/admin/tilesets', ['name' => 'Côte d’Azur', 'regions' => []]);
        self::assertResponseStatusCodeSame(422);
        $this->post('/api/admin/tilesets', ['name' => 'X', 'regions' => ['atlantide']]);
        self::assertResponseStatusCodeSame(422);

        $this->post('/api/admin/tilesets', ['name' => 'Côte d’Azur', 'regions' => ['monaco', 'france'], 'access' => 'key', 'schedule' => 'weekly']);
        self::assertResponseStatusCodeSame(201);
        $tileset = $this->data();
        self::assertSame('cote-d-azur', $tileset['slug']);
        self::assertFalse($tileset['published']);
        self::assertNotNull($tileset['nextRunAt']);

        $this->post('/api/admin/tilesets', ['name' => 'Autre', 'slug' => 'cote-d-azur', 'regions' => ['monaco']]);
        self::assertResponseStatusCodeSame(409);

        // Une région contenue dans une autre de la liste est retirée (données en double, fusion inutile).
        $this->post('/api/admin/tilesets', ['name' => 'Europe', 'regions' => ['france', 'europe', 'monaco']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['europe'], $this->data()['regions']);

        $id = $tileset['id'];
        self::assertIsString($id);
        $this->post('/api/admin/tilesets/'.$id.'/build', []);
        self::assertResponseStatusCodeSame(202);
        $job = $this->data();
        self::assertSame('queued', $job['status']);
        $this->post('/api/admin/tilesets/'.$id.'/build', []);
        self::assertResponseStatusCodeSame(409);

        // Suppression refusée tant qu'une génération est active ; annulation d'une génération en attente.
        $this->client->request('DELETE', '/api/admin/tilesets/'.$id, [], [], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);
        $jobId = $job['id'];
        self::assertIsString($jobId);
        $this->post('/api/admin/jobs/'.$jobId.'/cancel', []);
        self::assertResponseIsSuccessful();
        self::assertSame('cancelled', $this->data()['status']);

        $this->client->request('DELETE', '/api/admin/tilesets/'.$id, [], [], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(204);
    }

    public function testApiKeySecretIsShownOnceAndOnlyItsHashIsPublished(): void
    {
        $this->client->loginUser($this->admin());
        $this->post('/api/admin/keys', ['name' => 'Site vitrine', 'origins' => ['https://www.exemple.fr/']]);
        self::assertResponseStatusCodeSame(201);
        $key = $this->data();
        $secret = $key['secret'];
        self::assertIsString($secret);
        self::assertStringStartsWith('atl_', $secret);
        self::assertSame(['https://www.exemple.fr'], $key['origins']);

        $this->client->request('GET', '/api/admin/keys');
        self::assertStringNotContainsString($secret, (string) $this->client->getResponse()->getContent());

        $config = (string) file_get_contents($this->paths->runtime().'/config.json');
        self::assertStringNotContainsString($secret, $config);
        self::assertStringContainsString(hash('sha256', $secret), $config);

        $id = $key['id'];
        self::assertIsString($id);
        $this->post('/api/admin/keys/'.$id.'/revoke', []);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString(hash('sha256', $secret), (string) file_get_contents($this->paths->runtime().'/config.json'));

        $this->post('/api/admin/keys', ['name' => 'X', 'origins' => ['javascript:alert(1)']]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testSettingsValidation(): void
    {
        $this->client->loginUser($this->admin());
        $this->client->jsonRequest('PUT', '/api/admin/settings', [
            'publicUrl' => 'https://cartes.exemple.fr/chemin', 'geofabrikUrl' => 'http://download.geofabrik.de',
            'corsOrigins' => ['ftp://x'], 'javaMemory' => '4 Go',
        ], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('PUT', '/api/admin/settings', [
            'publicUrl' => 'https://cartes.exemple.fr/', 'corsOrigins' => ['*'], 'javaMemory' => '4G', 'cacheMaxAge' => 600,
        ], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseIsSuccessful();
        self::assertSame('https://cartes.exemple.fr', $this->data()['publicUrl']);
        self::assertSame('4g', $this->data()['javaMemory']);
    }

    public function testAdminCannotDeleteOwnAccount(): void
    {
        $admin = $this->admin();
        $this->client->loginUser($admin);
        $this->client->request('DELETE', '/api/admin/users/'.$admin->getId(), [], [], ['HTTP_X_XSRF_TOKEN' => 'tok']);

        self::assertResponseStatusCodeSame(409);
    }

    private function admin(): User
    {
        $user = new User('admin@example.test');
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword('inutilisé');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @param array<string, mixed> $payload */
    private function post(string $uri, array $payload): void
    {
        $this->client->jsonRequest('POST', $uri, $payload, ['HTTP_X_XSRF_TOKEN' => 'tok']);
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return array_filter($data, static fn (int|string $k): bool => \is_string($k), \ARRAY_FILTER_USE_KEY);
    }
}
