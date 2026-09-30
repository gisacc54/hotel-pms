<?php

namespace Tests\Feature\Authorization;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The React UI hides links by permission (a convenience; the server decides, rule 7). Its
 * permission strings must be real Permission values and match what the linked routes require.
 */
class PermissionStringsTest extends TestCase
{
    /**
     * @return list<array{file: string, href: string|null, permission: string}>
     */
    private function frontendPermissions(): array
    {
        $found = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            if (! in_array($file->getExtension(), ['js', 'jsx'], true)) {
                continue;
            }

            foreach (explode("\n", $file->getContents()) as $line) {
                if (preg_match_all("/(?:permission:\\s*|can\\(\\s*)'([^']+)'/", $line, $matches) === 0) {
                    continue;
                }

                preg_match("/href:\\s*'([^']+)'/", $line, $href);

                foreach ($matches[1] as $permission) {
                    $found[] = ['file' => $file->getRelativePathname(), 'href' => $href[1] ?? null, 'permission' => $permission];
                }
            }
        }

        return $found;
    }

    public function test_frontend_permission_strings_are_permission_values(): void
    {
        $found = $this->frontendPermissions();
        $this->assertGreaterThanOrEqual(7, count($found), 'The scan found the navigation and dashboard items.');

        $unknown = array_filter($found, fn (array $item): bool => Permission::tryFrom($item['permission']) === null);

        $this->assertSame([], array_values($unknown));
    }

    public function test_each_linked_route_requires_the_permission_that_shows_its_link(): void
    {
        foreach ($this->frontendPermissions() as $item) {
            if ($item['href'] === null) {
                continue;
            }

            $route = Route::getRoutes()->match(Request::create($item['href']));

            $this->assertContains(
                'can:'.$item['permission'],
                $route->gatherMiddleware(),
                "{$item['file']}: {$item['href']} is shown for {$item['permission']} but the route does not require it.",
            );
        }
    }
}
