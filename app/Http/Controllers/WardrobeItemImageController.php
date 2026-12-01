<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WardrobeItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WardrobeItemImageController extends Controller
{
    public function __invoke(Request $request, int $wardrobeItem): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $item = WardrobeItem::query()
            ->whereKey($wardrobeItem)
            ->where('user_id', $user->id)
            ->firstOrFail();

        abort_unless(Storage::disk('local')->exists($item->image_path), 404);

        return Storage::disk('local')->response($item->image_path);
    }
}
