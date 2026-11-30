<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Infrastructure\Environment\LocalOcr;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Points 50, 57: any PDF – a scan, one with a text layer, one from the Drucken function – page by page. The page count
 * comes from the text tool (one form feed per page), else from the file itself; a page is drawn by Imagick where the
 * server has it, else by the tool the text recognition uses (app pdftopng or a system pdftoppm).
 */
final class PdfPages
{
    private const int DPI = 150;

    private const int TIMEOUT = 60;

    public static function count(string $path): ?int
    {
        try {
            $tool = app(LocalOcr::class)->pdfTextTool();
            if ($tool !== null) {
                $process = new Process([$tool, '-enc', 'UTF-8', $path, '-']);
                $process->setTimeout(self::TIMEOUT);
                $process->run();
                if ($process->isSuccessful()) {
                    $pages = explode("\f", $process->getOutput());
                    if (count($pages) > 1 && trim((string) end($pages)) === '') {
                        array_pop($pages);
                    }

                    return count($pages);
                }
            }
        } catch (Throwable) {
        }
        $bytes = @file_get_contents($path);
        $found = is_string($bytes) ? preg_match_all('~/Type\s*/Page(?![a-zA-Z])~', $bytes) : 0;

        return $found > 0 ? $found : null;
    }

    /** One page (1 = first) as a GD picture on white, null when no tool can draw it or the page is not there. */
    public static function draw(string $path, int $page): ?\GdImage
    {
        return self::imagick($path, $page) ?? self::tool($path, $page);
    }

    private static function imagick(string $path, int $page): ?\GdImage
    {
        if (! class_exists(\Imagick::class)) {
            return null;
        }
        try {
            $im = new \Imagick;
            $im->setResolution(self::DPI, self::DPI);
            $im->readImage($path.'['.($page - 1).']');
            $im->setImageBackgroundColor('white');
            $im = $im->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $im->setImageFormat('png');
            $image = @imagecreatefromstring($im->getImageBlob());
            $im->clear();

            return $image === false ? null : $image;
        } catch (Throwable) {
            return null;
        }
    }

    private static function tool(string $path, int $page): ?\GdImage
    {
        $dir = storage_path('app/ocr/tmp/look-'.bin2hex(random_bytes(6)));
        try {
            [$binary, $kind] = app(LocalOcr::class)->renderTool() ?? [null, null];
            if ($binary === null) {
                return null;
            }
            File::ensureDirectoryExists($dir);
            $process = new Process([$binary, '-f', (string) $page, '-l', (string) $page, '-r', (string) self::DPI, ...($kind === 'pdftoppm' ? ['-png'] : []), $path, $dir.'/p']);
            $process->setTimeout(self::TIMEOUT);
            $process->run();
            $png = (glob($dir.'/p-*.png') ?: [])[0] ?? null;
            $image = $png === null ? false : @imagecreatefromstring((string) file_get_contents($png));

            return $image === false ? null : $image;
        } catch (Throwable) {
            return null;
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
