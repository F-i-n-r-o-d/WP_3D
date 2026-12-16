<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A module that imports the bare name "three" only loads when the page has the
 * import map from partials/three.blade.php. This walks the import graph of every
 * script a view loads and fails when a view reaches "three" without the partial.
 */
class ThreeImportMapTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    public function test_every_view_that_reaches_three_includes_the_import_map(): void
    {
        $views = glob($this->root.'/resources/views/{,*/,*/*/}*.blade.php', GLOB_BRACE);
        $checked = 0;

        foreach ($views as $view) {
            $source = file_get_contents($view);
            preg_match_all("~js/([a-z0-9_-]+\.js)~", $source, $scripts);

            foreach (array_unique($scripts[1]) as $script) {
                if (! $this->reachesThree($script)) {
                    continue;
                }
                $checked++;
                $this->assertTrue(
                    str_contains($source, "@include('partials.three')"),
                    basename($view)." loads js/$script, which imports three: add @include('partials.three') to its head stack."
                );
            }
        }

        $this->assertGreaterThan(0, $checked, 'No view reaches three: the import scan is broken.');
    }

    private function reachesThree(string $file, array &$seen = []): bool
    {
        if (isset($seen[$file])) {
            return false;
        }
        $seen[$file] = true;
        $path = $this->root.'/public/js/'.$file;
        if (! is_file($path)) {
            return false;
        }
        $source = file_get_contents($path);
        if (preg_match("~(from|import\()\s*['\"]three['\"/]~", $source)) {
            return true;
        }
        preg_match_all("~(?:from|import\()\s*['\"]\./([a-z0-9_-]+\.js)['\"]~", $source, $imports);
        foreach ($imports[1] as $import) {
            if ($this->reachesThree($import, $seen)) {
                return true;
            }
        }

        return false;
    }
}
