<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class BrandImageController extends Controller
{
    public function preview(Request $request)
    {
        return $this->__invoke($request, 'preview');
    }

    public function logo(Request $request)
    {
        $logoPath = Setting::where('key', 'site_logo')->value('value');
        $disk = Storage::disk('public');
        $source = $logoPath && $disk->exists($logoPath) ? $disk->get($logoPath) : '';
        $bytes = Cache::remember('storefront-logo-webp-'.hash('sha256', $source), 86400, function () use ($source) {
            $image = imagecreatetruecolor(260, 148);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
            $logo = $source !== '' ? @imagecreatefromstring($source) : false;
            if ($logo) {
                $scale = min(260 / imagesx($logo), 148 / imagesy($logo));
                $width = max(1, (int) round(imagesx($logo) * $scale));
                $height = max(1, (int) round(imagesy($logo) * $scale));
                imagecopyresampled($image, $logo, (int) ((260 - $width) / 2), (int) ((148 - $height) / 2), 0, 0, $width, $height, imagesx($logo), imagesy($logo));
                imagedestroy($logo);
            } else {
                imagestring($image, 5, 98, 66, 'Designs', imagecolorallocatealpha($image, 53, 43, 73, 0));
            }
            ob_start();
            imagewebp($image, null, 82);
            $bytes = ob_get_clean();
            imagedestroy($image);

            return $bytes;
        });
        $response = response($bytes, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=86400']);
        $response->setEtag(hash('sha256', $bytes));
        $response->isNotModified($request);

        return $response;
    }

    public function __invoke(Request $request, string $variant)
    {
        $logoPath = Setting::where('key', 'site_logo')->value('value');
        $disk = Storage::disk('public');
        $logoBytes = $logoPath && $disk->exists($logoPath) ? $disk->get($logoPath) : '';
        $isPreview = $variant === 'preview';
        $iconSize = match ($variant) {
            'icon192' => 192, 'icon512' => 512, default => 180
        };
        $width = $isPreview ? 1200 : $iconSize;
        $height = $isPreview ? 630 : $iconSize;
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 253, 249));
        $previewArtwork = $isPreview && is_file(public_path('images/social-preview.png'))
            ? @imagecreatefrompng(public_path('images/social-preview.png')) : false;

        if ($previewArtwork) {
            imagecopyresampled($image, $previewArtwork, 0, 0, 0, 0, 1200, 630, imagesx($previewArtwork), imagesy($previewArtwork));
            imagedestroy($previewArtwork);
        } elseif ($isPreview) {
            imagesetthickness($image, 3);
            imageellipse($image, 600, 315, 1080, 440, imagecolorallocate($image, 214, 200, 225));
            imageellipse($image, 600, 315, 960, 550, imagecolorallocate($image, 216, 201, 183));
        }

        $logo = $logoBytes !== '' ? @imagecreatefromstring($logoBytes) : false;
        if ($logo !== false) {
            $maxWidth = $isPreview ? 270 : (int) ($iconSize * 0.85);
            $maxHeight = $isPreview ? 100 : (int) ($iconSize * 0.85);
            $scale = min($maxWidth / imagesx($logo), $maxHeight / imagesy($logo));
            $logoWidth = max(1, (int) round(imagesx($logo) * $scale));
            $logoHeight = max(1, (int) round(imagesy($logo) * $scale));
            $logoX = $isPreview ? 980 - (int) ($logoWidth / 2) : (int) (($width - $logoWidth) / 2);
            $logoY = $isPreview ? 95 - (int) ($logoHeight / 2) : (int) (($height - $logoHeight) / 2);
            imagecopyresampled($image, $logo, $logoX, $logoY, 0, 0, $logoWidth, $logoHeight, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        } else {
            $mark = imagecreatetruecolor(100, 60);
            imagefill($mark, 0, 0, imagecolorallocate($mark, 255, 253, 249));
            imagestring($mark, 5, 20, 22, 'Designs', imagecolorallocate($mark, 53, 43, 73));
            $markWidth = $isPreview ? 220 : 160;
            $markHeight = (int) ($markWidth * .6);
            $markX = $isPreview ? 980 - (int) ($markWidth / 2) : (int) (($width - $markWidth) / 2);
            $markY = $isPreview ? 95 - (int) ($markHeight / 2) : (int) (($height - $markHeight) / 2);
            imagecopyresampled($image, $mark, $markX, $markY, 0, 0, $markWidth, $markHeight, 100, 60);
            imagedestroy($mark);
        }

        ob_start();
        $isJpeg = $request->routeIs('brand.preview');
        if ($isJpeg) {
            imagejpeg($image, null, 88);
        } else {
            imagepng($image);
        }
        $bytes = ob_get_clean();
        imagedestroy($image);

        $response = response($bytes, 200, ['Content-Type' => $isJpeg ? 'image/jpeg' : 'image/png', 'Cache-Control' => 'public, max-age=3600']);
        $response->setEtag(hash('sha256', $bytes));
        $response->isNotModified($request);

        return $response;
    }
}
