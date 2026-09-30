<?php

namespace Tests\Support;

use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;

/**
 * Like the framework's withoutVite() fake, but also stubs fonts(): `@fonts` in admin.blade.php
 * would otherwise read public/build/fonts-manifest.json, making tests depend on a local build.
 */
class FakeVite extends Vite
{
    public function __invoke($entrypoints, $buildDirectory = null)
    {
        return new HtmlString('');
    }

    public function __call($method, $parameters)
    {
        return '';
    }

    public function __toString()
    {
        return '';
    }

    public function fonts($aliases = null)
    {
        return new HtmlString('');
    }

    public function reactRefresh()
    {
        return '';
    }

    public function preloadedAssets()
    {
        return [];
    }

    public function useIntegrityKey($key)
    {
        return $this;
    }

    public function useBuildDirectory($path)
    {
        return $this;
    }

    public function useHotFile($path)
    {
        return $this;
    }

    public function withEntryPoints($entryPoints)
    {
        return $this;
    }

    public function useScriptTagAttributes($attributes)
    {
        return $this;
    }

    public function useStyleTagAttributes($attributes)
    {
        return $this;
    }

    public function usePreloadTagAttributes($attributes)
    {
        return $this;
    }

    public function content($asset, $buildDirectory = null)
    {
        return '';
    }

    public function asset($asset, $buildDirectory = null)
    {
        return '';
    }
}
