<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ImageUploadService
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    private const ALLOWED_DIRECTORIES = ['places', 'events', 'gallery', 'avatars', 'evidence', 'location-reports'];

    public function store(UploadedFile $file, string $directory): string
    {
        $cleanDir = trim($directory, '/\\');
        if (! in_array($cleanDir, self::ALLOWED_DIRECTORIES, true)) {
            throw new InvalidArgumentException('Invalid upload destination directory.');
        }

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: '');
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Unsupported file type.');
        }

        $filename = Str::uuid()->toString() . '.' . $extension;

        return $file->storeAs($cleanDir, $filename, 'public');
    }

    public function delete(?string $path): void
    {
        if (! $path || str_contains($path, '..')) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/' . ltrim($path, '/'));
    }
}
