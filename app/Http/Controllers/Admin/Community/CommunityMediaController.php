<?php

namespace App\Http\Controllers\Admin\Community;

use App\Http\Controllers\Controller;
use App\Services\Community\CommunityCloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunityMediaController extends Controller
{
    public function __construct(private readonly CommunityCloudinaryService $cloudinary) {}

    public function sign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:image,video'],
            'filename' => ['required', 'string', 'max:255'],
            'bytes' => ['required', 'integer', 'min:1'],
            'mime' => ['nullable', 'string', 'max:100'],
        ]);

        $ticket = $this->cloudinary->createUploadTicket(
            $data['kind'],
            $data['filename'],
            (int) $data['bytes'],
            $data['mime'] ?? null,
        );

        return response()->json($ticket, 201);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:image,video'],
            'public_id' => ['required', 'string', 'max:255'],
            'version' => ['required'],
            'signature' => ['required', 'string', 'max:120'],
            'secure_url' => ['required', 'string', 'max:1024'],
            'duration' => ['nullable', 'numeric', 'min:0', 'max:86400'],
        ]);

        $asset = $this->cloudinary->verifyUploadedAsset(
            $data['kind'],
            $data['public_id'],
            $data['version'],
            $data['signature'],
            $data['secure_url'],
            isset($data['duration']) ? (float) $data['duration'] : null,
        );

        return response()->json(['asset' => $asset]);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        abort_unless($this->cloudinary->localUploadsEnabled(), 404);

        $maxKb = (int) ceil(((int) config('community.media.image.max_bytes', 10 * 1024 * 1024)) / 1024);

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.$maxKb],
        ], [
            'file.image' => 'El archivo debe ser una imagen (JPG, PNG, WEBP o GIF).',
            'file.max' => 'La imagen supera el tamaño máximo permitido.',
        ]);

        $asset = $this->cloudinary->storeLocalImage($request->file('file'));

        return response()->json(['asset' => $asset], 201);
    }
}
