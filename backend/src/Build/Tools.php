<?php

declare(strict_types=1);

namespace App\Build;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/** Outils externes de génération, installés dans l'image Docker. */
final readonly class Tools
{
    public function __construct(
        // Préfixe ATLAS_ : Planetiler lit toute variable PLANETILER_* comme une de ses options.
        #[Autowire('%env(default:atlas_java_bin:ATLAS_JAVA_BIN)%')]
        public string $java,
        #[Autowire('%env(default:atlas_planetiler_jar:ATLAS_PLANETILER_JAR)%')]
        public string $planetilerJar,
        #[Autowire('%env(default:atlas_osmium_bin:ATLAS_OSMIUM_BIN)%')]
        public string $osmium,
    ) {
    }

    /** @return array{java: string|null, planetiler: string|null, osmium: string|null} */
    public function versions(): array
    {
        return [
            'java' => $this->firstLine([$this->java, '-version'], true),
            'planetiler' => is_file($this->planetilerJar) ? $this->firstLine([$this->java, '-jar', $this->planetilerJar, 'version'], false, '/\d+\.\d+\.\d+\S*/') : null,
            'osmium' => $this->firstLine([$this->osmium, '--version']),
        ];
    }

    /** @param list<string> $command */
    private function firstLine(array $command, bool $stderr = false, ?string $pattern = null): ?string
    {
        try {
            $process = new Process($command, null, null, null, 30);
            $process->run();
        } catch (\Throwable) {
            return null;
        }
        if (!$process->isSuccessful()) {
            return null;
        }
        $output = $stderr ? $process->getErrorOutput() : $process->getOutput();
        if (null !== $pattern) {
            return 1 === preg_match($pattern, $output, $m) ? $m[0] : null;
        }
        $line = trim(strtok($output, "\n") ?: '');

        return '' === $line ? null : $line;
    }
}
