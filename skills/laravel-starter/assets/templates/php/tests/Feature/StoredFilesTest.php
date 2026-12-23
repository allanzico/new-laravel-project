<?php

use App\Models\User;
use App\Services\FileService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('serves private files only to their owner', function () {
    Storage::fake('s3');
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $service = app(FileService::class);
    $file = $service->upload($owner, UploadedFile::fake()->createWithContent('note.txt', 'hello'));
    expect($service->download($owner, $file)->getStatusCode())->toBe(200);
    expect(fn () => $service->download($other, $file))->toThrow(AuthorizationException::class);
    expect(fn () => $service->delete($other, $file))->toThrow(AuthorizationException::class);
    $service->delete($owner, $file);
    Storage::disk('s3')->assertMissing($file->key);
    $this->assertDatabaseCount('stored_files', 0);
});
