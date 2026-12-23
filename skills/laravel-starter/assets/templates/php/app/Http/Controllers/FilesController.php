<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Services\FileService;
use App\Services\Principal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FilesController
{
    public function __construct(private FileService $files) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(StoredFile::where('user_id', Principal::from($request)->id)->latest()->paginate(25));
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file']]);
        $upload = $request->file('file');
        abort_unless($upload instanceof UploadedFile, 422);
        $file = $this->files->upload(Principal::from($request), $upload);

        return $request->is('api/*') ? response()->json(['data' => $file], 201) : back();
    }

    public function download(Request $request, StoredFile $file): StreamedResponse
    {
        return $this->files->download(Principal::from($request), $file);
    }

    public function destroy(Request $request, StoredFile $file): JsonResponse|RedirectResponse
    {
        $this->files->delete(Principal::from($request), $file);

        return $request->is('api/*') ? response()->json(null, 204) : back();
    }
}
