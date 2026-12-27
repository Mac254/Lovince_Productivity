<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Users\Events\PasswordChanged;
use App\Modules\Users\Http\Resources\UserResource;
use App\Modules\Users\Models\User;
use App\Modules\Users\Services\AccountTimezone;
use App\Modules\Users\Services\ExpiredNotes;
use App\Shared\Http\Controllers\Controller;
use App\Shared\Support\WebpImage;
use App\Support\Contract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    private const AVATAR_DISK = 'local';

    public function update(Request $request): UserResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:'.Contract::PROFILE_NAME_MAX],
            'timezone' => ['sometimes', 'required', 'string', 'timezone:all_with_bc'],
        ]);

        $user = $request->user();
        if (isset($validated['timezone'])) {
            AccountTimezone::change($user, $validated['timezone']);
        }
        $user->update(Arr::except($validated, 'timezone'));

        return UserResource::make($user);
    }

    public function notes(Request $request): JsonResponse
    {
        $user = $request->user()->refresh();
        $current = ExpiredNotes::clear($user->notes ?? '', today());
        if ($current !== ($user->notes ?? '')) {
            $user->forceFill(['notes' => $current !== '' ? $current : null, 'notes_updated_at' => now()])->save();
        }

        return $this->notesResponse($user);
    }

    public function saveNotes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['present', 'nullable', 'string', 'max:'.Contract::NOTES_MAX],
        ]);

        $user = $request->user();
        $notes = is_string($validated['notes']) && trim($validated['notes']) !== '' ? rtrim($validated['notes']) : null;
        $user->forceFill(['notes' => $notes, 'notes_updated_at' => now()])->save();

        return $this->notesResponse($user);
    }

    private function notesResponse(User $user): JsonResponse
    {
        return response()->json(['data' => [
            'notes' => $user->notes ?? '',
            'updated_at' => $user->notes_updated_at?->toIso8601String(),
        ]]);
    }

    public function password(Request $request): Response
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $request->user()->forceFill(['password' => $validated['password'], 'must_change_password' => false])->save();
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        event(new PasswordChanged($request->user()));
        Log::info('auth.password_changed', ['user_id' => $request->user()->id, 'ip' => $request->ip()]);

        return response()->noContent();
    }

    public function storeAvatar(Request $request): UserResource
    {
        $request->validate([
            'avatar' => [
                'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.Contract::AVATAR_MAX_KB,
                'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            ],
        ]);

        $user = $request->user();
        $file = $request->file('avatar');
        $path = WebpImage::store($file, 'avatars', $user->id.'-'.Str::random(32), self::AVATAR_DISK, 512, 'avatar');

        $previous = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();
        if ($previous) {
            Storage::disk(self::AVATAR_DISK)->delete($previous);
        }

        return UserResource::make($user);
    }

    public function showAvatar(Request $request): StreamedResponse
    {
        $path = $request->user()->avatar_path;
        abort_unless($path && Storage::disk(self::AVATAR_DISK)->exists($path), 404);

        return Storage::disk(self::AVATAR_DISK)->response($path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function destroyAvatar(Request $request): UserResource
    {
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk(self::AVATAR_DISK)->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return UserResource::make($user);
    }
}
