<?php

namespace App\Http\Controllers;

use App\Models\ServiceOrderPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ServiceOrderPhotoController extends Controller
{
    public function __invoke(Request $request, ServiceOrderPhoto $photo)
    {
        Gate::authorize('viewPhoto', [$photo->serviceOrder, $photo]);
        abort_unless(Storage::disk('service_order_photos')->exists($photo->file_path), 404);
        $data = $request->validate(['download' => ['sometimes', 'boolean']]);
        $headers = ['Content-Type' => $photo->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox"];

        return Storage::disk('service_order_photos')->response($photo->file_path, 'fotografia-'.$photo->id.'.'.match ($photo->mime_type) {
            'image/jpeg' => 'jpg', 'image/webp' => 'webp', default => 'png'
        }, $headers, ($data['download'] ?? false) ? 'attachment' : 'inline');
    }
}
