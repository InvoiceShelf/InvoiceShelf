<?php

namespace App\Platform\Modules\Infrastructure;

use Illuminate\Http\Request;
use InvoiceShelf\Modules\Contracts\Host\AssetUrlResolver;

final class ModuleAssetUrlResolver implements AssetUrlResolver
{
    public function __construct(private readonly Request $request) {}

    public function script(string $registeredName): string
    {
        $this->assertName($registeredName);

        return $this->absolute("modules/scripts/{$registeredName}");
    }

    public function style(string $registeredName): string
    {
        $this->assertName($registeredName);

        return $this->absolute("modules/styles/{$registeredName}");
    }

    public function api(string $path): string
    {
        return $this->absolute('api/v1/'.ltrim($path, '/'));
    }

    private function absolute(string $path): string
    {
        return rtrim($this->request->getSchemeAndHttpHost(), '/').'/'.ltrim($path, '/');
    }

    private function assertName(string $name): void
    {
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
            throw new \InvalidArgumentException('Module asset names must be registered names without path separators.');
        }
    }
}
