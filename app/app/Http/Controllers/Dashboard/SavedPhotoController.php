<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\SavedPhoto;
use App\Services\Files\FileStore;
use App\Services\Photos\SavedPhotoService;
use App\Support\CurrentShop;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** সংরক্ষিত ছবি (§8.11): find by mobile number, reprint, delete. This shop's photos only. */
class SavedPhotoController extends Controller
{
    public function __construct(private SavedPhotoService $saved, private CurrentShop $current) {}

    public function index(Request $request): Response
    {
        $this->authorize('work', $this->current->get());
        $phone = Phone::normalize((string) $request->query('phone'));
        $valid = $phone !== null && preg_match('/^01[3-9]\d{8}$/', $phone);

        return Inertia::render('dashboard/SavedPhotos', [
            'phone' => $phone,
            'searched' => $phone !== null,
            'photos' => $valid ? $this->saved->forPhone($phone)->map(fn (SavedPhoto $p) => [
                'id' => $p->id,
                'preset' => $p->photoPreset?->label(),
                'default_copies' => $p->photoPreset?->default_copies ?? 4,
                'thumb_url' => route('dashboard.saved-photos.image', $p),
                'saved_at' => $p->created_at->toIso8601String(),
                'expires_at' => $p->expires_at->toIso8601String(),
            ])->values() : [],
            'days' => (int) $this->current->get()->saved_photo_days,
        ]);
    }

    public function reprint(Request $request): RedirectResponse
    {
        $shop = $this->current->get();
        $this->authorize('work', $shop);

        $data = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:20'],
            'photos.*.id' => ['required', 'integer'],
            'photos.*.copies' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $photos = SavedPhoto::query()
            ->whereIn('id', array_column($data['photos'], 'id'))
            ->whereNull('deleted_at')
            ->where('expires_at', '>', now())
            ->get();

        abort_if($photos->count() !== count($data['photos']), 404);

        $copies = collect($data['photos'])->mapWithKeys(fn ($p) => [(int) $p['id'] => (int) $p['copies']])->all();
        $this->saved->reprint($shop, $photos, $copies, $request->user());

        return to_route('dashboard');
    }

    public function destroy(SavedPhoto $photo): RedirectResponse
    {
        abort_unless(request()->user()->belongsToShop($photo->shop_id), 403);
        $this->saved->delete($photo);

        return back();
    }

    public function image(SavedPhoto $photo, FileStore $files): StreamedResponse
    {
        abort_unless(request()->user()->belongsToShop($photo->shop_id), 403);
        $path = request()->boolean('full') ? $photo->final_image_path : ($photo->thumbnail_path ?? $photo->final_image_path);
        abort_unless($photo->isActive() && $path && $files->exists($path), 404);

        return $files->disk()->response($path, 'saved-'.$photo->id.'.jpg', ['Cache-Control' => 'private, max-age=300']);
    }
}
