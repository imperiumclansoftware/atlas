<?php

declare(strict_types=1);

namespace App\Build;

/** Journal texte d'une génération (<données>/logs/<id>.log), horodaté ligne à ligne. */
final class JobLog
{
    /** @var resource */
    private $handle;

    public function __construct(private readonly string $file)
    {
        $handle = fopen($file, 'a');
        if (false === $handle) {
            throw new \RuntimeException('Journal de génération impossible à ouvrir.');
        }
        @chmod($file, 0640);
        $this->handle = $handle;
    }

    public function __destruct()
    {
        if (\is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    public function write(string $message): void
    {
        $time = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach (preg_split('/\R/', rtrim($message)) ?: [] as $line) {
            fwrite($this->handle, '['.$time.'] '.$line."\n");
        }
        fflush($this->handle);
    }

    /** Recopie la sortie brute d'un outil (Planetiler, osmium), sans horodatage supplémentaire. */
    public function raw(string $output): void
    {
        fwrite($this->handle, $output);
        fflush($this->handle);
    }

    public function path(): string
    {
        return $this->file;
    }

    /** Fin du journal (pour l'affichage), au plus $maxBytes octets, coupée sur une ligne entière. */
    public static function tail(string $file, int $maxBytes = 65536): string
    {
        $size = @filesize($file);
        if (false === $size) {
            return '';
        }
        $handle = fopen($file, 'r');
        if (false === $handle) {
            return '';
        }
        $start = max(0, $size - $maxBytes);
        fseek($handle, $start);
        $content = (string) stream_get_contents($handle);
        fclose($handle);
        if ($start > 0 && false !== ($cut = strpos($content, "\n"))) {
            $content = substr($content, $cut + 1);
        }

        return mb_scrub($content, 'UTF-8');
    }
}
