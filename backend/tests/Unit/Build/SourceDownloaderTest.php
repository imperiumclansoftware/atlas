<?php

declare(strict_types=1);

namespace App\Tests\Unit\Build;

use App\Build\JobLog;
use App\Build\SourceDownloader;
use App\Geofabrik\Region;
use App\Settings\Paths;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SourceDownloaderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/atlas-dl-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testRetriesWhenGeofabrikIsTemporarilyUnavailable(): void
    {
        $data = str_repeat('pbf', 1000);
        $responses = [
            new MockResponse(md5($data).'  monaco-latest.osm.pbf'),
            new MockResponse('', ['http_code' => 503]),
            new MockResponse($data),
        ];
        $downloader = new SourceDownloader(new MockHttpClient($responses), new Paths($this->dir, $this->dir), [0, 0]);
        $log = new JobLog($this->dir.'/job.log');

        $result = $downloader->fetch(new Region('monaco', 'Monaco', 'europe', 'https://download.geofabrik.de/europe/monaco-latest.osm.pbf'), $log, static function (): void {});

        self::assertTrue($result['downloaded']);
        self::assertSame(md5($data), $result['md5']);
        self::assertStringContainsString('nouvel essai', (string) file_get_contents($this->dir.'/job.log'));
    }

    public function testGivesUpOnPermanentErrors(): void
    {
        $downloader = new SourceDownloader(new MockHttpClient([new MockResponse('', ['http_code' => 404]), new MockResponse('', ['http_code' => 404])]), new Paths($this->dir, $this->dir), [0, 0]);

        $this->expectException(\Throwable::class);
        $downloader->fetch(new Region('x', 'X', null, 'https://download.geofabrik.de/x-latest.osm.pbf'), new JobLog($this->dir.'/job.log'), static function (): void {});
    }
}
