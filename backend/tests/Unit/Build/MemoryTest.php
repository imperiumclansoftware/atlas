<?php

declare(strict_types=1);

namespace App\Tests\Unit\Build;

use App\Build\Builder;
use App\Build\Memory;
use PHPUnit\Framework\TestCase;

final class MemoryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/atlas-memory-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir.'/meminfo', "MemTotal:       32498752 kB\nMemAvailable:   20971520 kB\n");
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function testAutomaticHeapIsHalfOfAvailableMemory(): void
    {
        $memory = new Memory($this->dir.'/meminfo', $this->dir.'/absent', $this->dir.'/absent');
        self::assertSame(20 * 1024 ** 3, $memory->available());
        self::assertSame(10 * 1024 ** 3, $memory->heap(''));
        self::assertSame('-Xmx10240m', Memory::javaOption($memory->heap('')));
    }

    public function testContainerLimitBoundsAvailableMemory(): void
    {
        file_put_contents($this->dir.'/max', (string) (8 * 1024 ** 3));
        file_put_contents($this->dir.'/current', (string) (2 * 1024 ** 3));
        $memory = new Memory($this->dir.'/meminfo', $this->dir.'/max', $this->dir.'/current');
        self::assertSame(6 * 1024 ** 3, $memory->available());
        self::assertSame(3 * 1024 ** 3, $memory->heap(''));
    }

    public function testExplicitSettingWins(): void
    {
        $memory = new Memory($this->dir.'/meminfo', $this->dir.'/absent', $this->dir.'/absent');
        self::assertSame(8 * 1024 ** 3, $memory->heap('8g'));
        self::assertSame(512 * 1024 ** 2, $memory->heap('512M'));
        self::assertSame('-XX:MaxRAMPercentage=50', Memory::javaOption(null));
    }

    public function testFailureMessagesExplainMemoryKills(): void
    {
        self::assertStringContainsString('faute de mémoire', Builder::failure('java', 137, false));
        self::assertStringContainsString('Mémoire Java insuffisante', Builder::failure('java', 1, true));
        self::assertSame('osmium a échoué (code 2). Voir le journal.', Builder::failure('osmium', 2, false));
    }
}
