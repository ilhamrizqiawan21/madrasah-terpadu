<?php

declare(strict_types=1);

test('asset links menautkan aplikasi Android ke domain agar terbuka tanpa bilah alamat', function (): void {
    $path = public_path('.well-known/assetlinks.json');

    expect(is_file($path))->toBeTrue();

    /** @var list<array{relation: list<string>, target: array{namespace: string, package_name: string, sha256_cert_fingerprints: list<string>}}> $links */
    $links = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    expect($links)->toHaveCount(1)
        ->and($links[0]['relation'])->toBe(['delegate_permission/common.handle_all_urls'])
        ->and($links[0]['target']['namespace'])->toBe('android_app')
        ->and($links[0]['target']['package_name'])->toBe('com.dikolaka.madrasah')
        ->and($links[0]['target']['sha256_cert_fingerprints'])->each->toMatch('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/');
});
