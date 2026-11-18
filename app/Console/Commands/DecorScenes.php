<?php

namespace App\Console\Commands;

use GdImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Cuts the moving elements out of the event illustrations ("scene" in config/decorations.php): each element becomes
 * its own transparent picture (<event>-scene-<side>-<name>.webp) and leaves a hole in the still background
 * (<event>-scene-<side>-base.webp), so that it can swing, pulse or clink in place on the storefront without showing
 * twice. The boxes are given on the left picture; the right picture, its mirror (with readable text), is cut in the
 * mirrored boxes. An event marked "scene_mirror" (no text) shows its left scene mirrored on the right instead.
 * Run again after changing a scene; the pictures are committed with the code.
 */
#[Signature('decor:scenes {event? : Only this event}')]
#[Description('Cut the moving elements out of the event illustrations')]
class DecorScenes extends Command
{
    public function handle(): int
    {
        $events = collect(config('decorations.events'))
            ->filter(fn (array $event) => ! empty($event['scene']))
            ->when($this->argument('event'), fn ($events, string $only) => $events->only($only));

        if ($events->isEmpty()) {
            $this->warn('Aucune scène à découper.');

            return self::FAILURE;
        }

        foreach ($events as $key => $event) {
            foreach (($event['scene_mirror'] ?? false) ? ['left'] : ['left', 'right'] as $side) {
                $base = imagecreatefromwebp(public_path("assets/images/decor/{$key}-{$side}.webp"));
                $this->transparent($base);
                $width = imagesx($base);

                foreach ($event['scene'] as [$name, [$x, $y, $w, $h]]) {
                    $x = $side === 'right' ? $width - $x - $w : $x;
                    $part = imagecreatetruecolor($w, $h);
                    $this->transparent($part);
                    imagefill($part, 0, 0, imagecolorallocatealpha($part, 0, 0, 0, 127));
                    imagecopy($part, $base, 0, 0, $x, $y, $w, $h);
                    imagewebp($part, public_path("assets/images/decor/{$key}-scene-{$side}-{$name}.webp"), 85);

                    // The hole the element leaves in the still background.
                    imagefilledrectangle($base, $x, $y, $x + $w - 1, $y + $h - 1, imagecolorallocatealpha($base, 0, 0, 0, 127));
                }

                imagewebp($base, public_path("assets/images/decor/{$key}-scene-{$side}-base.webp"), 85);
            }

            $this->info("{$key} : ".count($event['scene']).' éléments découpés.');
        }

        return self::SUCCESS;
    }

    private function transparent(GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }
}
