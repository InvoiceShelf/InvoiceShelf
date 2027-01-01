<?php

use App\Platform\Pdf\Rendering\ImageUtils;
use Illuminate\Support\Facades\Storage;

// 1x1 transparent PNG
const LOGO_PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\nIDATx\x9cc\x00\x01\x00\x00\x05\x00\x01\r\n-\xb4\x00\x00\x00\x00IEND\xaeB`\x82";

beforeEach(function () {
    Storage::fake('public');
    Storage::disk('public')->put('5/logo.png', LOGO_PNG);
});

test('a local logo path is encoded as before', function () {
    $src = ImageUtils::toBase64Src(Storage::disk('public')->path('5/logo.png'));

    expect($src)->toBe('data:image/png;base64,'.base64_encode(LOGO_PNG));
});

test('a logo URL on the public disk is read from that disk', function () {
    $src = ImageUtils::toBase64Src(url(Storage::disk('public')->url('5/logo.png')));

    expect($src)->toBe('data:image/png;base64,'.base64_encode(LOGO_PNG));
});

test('a logo URL whose file is missing gives an empty source instead of an error', function () {
    expect(ImageUtils::toBase64Src(url(Storage::disk('public')->url('5/missing.png'))))->toBe('');
    expect(ImageUtils::toBase64Src('https://cdn.example.com/logo.png'))->toBe('');
});

test('a logo URL on another host is not read from the public disk', function () {
    expect(ImageUtils::toBase64Src('https://other-host.example'.Storage::disk('public')->url('5/logo.png')))->toBe('');
});

test('a logo URL with a backslash is not read from the public disk', function () {
    expect(ImageUtils::toBase64Src(url(Storage::disk('public')->url('5\\..\\5/logo.png'))))->toBe('');
});
