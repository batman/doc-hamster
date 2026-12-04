<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Infrastructure\Extensions\Catalogue;
use App\Infrastructure\Extensions\Extensions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Point 64 (Sprachnotizen): the files of the installed speech packs for the browser – the Whisper model in the layout
 * transformers.js asks for (`<model>/config.json`, `<model>/onnx/…`) and the engine (transformers.js, the ONNX Runtime
 * glue and wasm). The browser recognises the speech itself (modules/voice.js, js/speech-worker.js); the server only
 * hands out these pinned files.
 */
final class SpeechController extends Controller
{
    /**
     * The packs the microphone needs, null while one is missing: [model name, engine base path, model base path].
     * Paths, not URLs: transformers.js only looks for local files under a path (else it skips preprocessor_config.json).
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    public static function ready(): ?array
    {
        $extensions = app(Extensions::class);
        if (! $extensions->isInstalled('speech-whisper-base') || ! $extensions->isInstalled('speech-engine')) {
            return null;
        }
        $path = static fn (string $to): string => rtrim((string) parse_url(url($to), PHP_URL_PATH), '/').'/';

        return ['whisper-base', $path('speech/engine'), $path('speech/models')];
    }

    public function model(Extensions $extensions, string $model, string $path): BinaryFileResponse
    {
        $ext = Catalogue::find('speech-'.$model);
        $name = basename($path);
        $expected = str_ends_with($name, '.onnx') ? 'onnx/'.$name : $name;
        abort_if($ext === null || $ext->group !== 'speech' || $ext->key === 'speech-engine' || $path !== $expected || ! in_array($name, array_column($ext->files, 'name'), true) || ! $extensions->isInstalled($ext->key), 404);

        return $this->file($extensions, $ext->dir.'/'.$name);
    }

    public function engine(Extensions $extensions, string $file): BinaryFileResponse
    {
        $ext = Catalogue::find('speech-engine');
        abort_if($ext === null || ! in_array($file, array_column($ext->files, 'name'), true) || ! $extensions->isInstalled($ext->key), 404);

        return $this->file($extensions, $ext->dir.'/'.$file);
    }

    private function file(Extensions $extensions, string $relative): BinaryFileResponse
    {
        $type = match (pathinfo($relative, PATHINFO_EXTENSION)) {
            'json' => 'application/json',
            'js', 'mjs' => 'text/javascript',
            'wasm' => 'application/wasm',
            default => 'application/octet-stream',
        };

        return response()->file($extensions->path($relative), ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=31536000, immutable']);
    }
}
