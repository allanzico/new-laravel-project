<?php

namespace App\Services;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class FileService
{
    private function disk(): FilesystemAdapter
    {
        $disk = config('filesystems.default');
        if (! in_array($disk, ['s3', 'r2'], true)) {
            throw new RuntimeException('Select a private S3 disk.');
        }

        return Storage::disk($disk);
    }

    public function upload(User $owner, UploadedFile $upload): StoredFile
    {
        abort_if($owner->suspended, 403);
        Validator::make(['file' => $upload], ['file' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,txt']])->validate();
        $key = 'users/'.$owner->id.'/'.Str::uuid();
        $name = Str::limit(preg_replace('/[^a-zA-Z0-9._ -]/', '_', basename($upload->getClientOriginalName())) ?: 'document', 180, '');
        if (! $this->disk()->put($key, $upload->getContent(), ['visibility' => 'private'])) {
            throw new RuntimeException('Upload failed.');
        }
        try {
            return StoredFile::create(['user_id' => $owner->id, 'key' => $key, 'name' => $name, 'bytes' => $upload->getSize()]);
        } catch (Throwable $e) {
            $this->disk()->delete($key);
            throw $e;
        }
    }

    public function download(User $owner, StoredFile $file): StreamedResponse
    {
        Gate::forUser($owner)->authorize('view', $file);

        return $this->disk()->download($file->key, $file->name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function temporaryUrl(User $owner, StoredFile $file): string
    {
        Gate::forUser($owner)->authorize('view', $file);

        return $this->disk()->temporaryUrl($file->key, now()->addMinutes(5), ['ResponseContentDisposition' => 'attachment']);
    }

    public function delete(User $owner, StoredFile $file): void
    {
        Gate::forUser($owner)->authorize('delete', $file);
        if (! $this->disk()->delete($file->key)) {
            throw new RuntimeException('Deletion failed.');
        }
        $file->delete();
    }
}
