<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BrandImageController extends Controller
{
    public function __invoke(Request $request, string $variant)
    {
        $logoPath = Setting::where('key', 'site_logo')->value('value');
        $disk = Storage::disk('public');
        $logoBytes = $logoPath && $disk->exists($logoPath) ? $disk->get($logoPath) : '';
        $isPreview = $variant === 'preview';
        $width = $isPreview ? 1200 : 180;
        $height = $isPreview ? 630 : 180;
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 253, 249));

        if ($isPreview) {
            imagesetthickness($image, 3);
            imageellipse($image, 600, 315, 1080, 440, imagecolorallocate($image, 214, 200, 225));
            imageellipse($image, 600, 315, 960, 550, imagecolorallocate($image, 216, 201, 183));
        }

        $logo = $logoBytes !== '' ? @imagecreatefromstring($logoBytes) : false;
        if ($logo !== false) {
            $maxWidth = $isPreview ? 660 : 156;
            $maxHeight = $isPreview ? 360 : 156;
            $scale = min($maxWidth / imagesx($logo), $maxHeight / imagesy($logo));
            $logoWidth = max(1, (int) round(imagesx($logo) * $scale));
            $logoHeight = max(1, (int) round(imagesy($logo) * $scale));
            imagecopyresampled($image, $logo, (int) (($width - $logoWidth) / 2), (int) (($height - $logoHeight) / 2), 0, 0, $logoWidth, $logoHeight, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        } else {
            $mark = imagecreatetruecolor(100, 60);
            imagefill($mark, 0, 0, imagecolorallocate($mark, 255, 253, 249));
            imagestring($mark, 5, 20, 22, 'Designs', imagecolorallocate($mark, 53, 43, 73));
            $markWidth = $isPreview ? 520 : 160;
            $markHeight = (int) ($markWidth * .6);
            imagecopyresampled($image, $mark, (int) (($width - $markWidth) / 2), (int) (($height - $markHeight) / 2), 0, 0, $markWidth, $markHeight, 100, 60);
            imagedestroy($mark);
        }

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        $response = response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600']);
        $response->setEtag(hash('sha256', $bytes));
        $response->isNotModified($request);

        return $response;
    }
}
