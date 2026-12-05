<?php

namespace App\Http\Controllers;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Picqer\Barcode\BarcodeGeneratorSVG;

/** Code 128 barcodes and QR codes for copy labels and member cards. */
class CodeController extends Controller
{
    public function barcode(string $code)
    {
        abort_unless(preg_match('/^[\x20-\x7E]{1,50}$/', $code), 404);
        $svg = (new BarcodeGeneratorSVG)->getBarcode($code, BarcodeGeneratorSVG::TYPE_CODE_128, 2, 50);

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=31536000']);
    }

    public function qr(string $code)
    {
        abort_unless(mb_strlen($code) <= 100, 404);
        $writer = new Writer(new ImageRenderer(new RendererStyle(160, 1), new SvgImageBackEnd));

        return response($writer->writeString($code), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=31536000']);
    }
}
