<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * Back-office avatars drawn here (initials, KOVA colours) instead of Filament's default ui-avatars.com, which loads
 * late and receives the team's names.
 */
class InitialsAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) filament()->getNameForDefaultAvatar($record));
        $initials = collect(preg_split('/\s+/u', $name))->filter()->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') ?: '?';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="#021732"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#ffffff" font-family="Inter, Arial, sans-serif" font-size="26" font-weight="700">'
            .htmlspecialchars($initials, ENT_XML1).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
