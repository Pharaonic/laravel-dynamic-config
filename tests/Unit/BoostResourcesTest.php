<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

const DYNAMIC_CONFIG_BOOST_ROOT = __DIR__.'/../../resources/boost';

it('has a guideline that names the skill', function () {
    $guideline = (string) file_get_contents(DYNAMIC_CONFIG_BOOST_ROOT.'/guidelines/core.blade.php');

    expect($guideline)->toContain('pharaonic/laravel-dynamic-config')
        ->and($guideline)->toContain('dynamic-config-development')
        ->and(substr_count($guideline, '@verbatim'))->toBe(substr_count($guideline, '@endverbatim'));
});

it('renders the guideline through blade with its code intact', function () {
    // Boost compiles the guideline with Blade, with the package's provider loaded.
    $rendered = Blade::render((string) file_get_contents(DYNAMIC_CONFIG_BOOST_ROOT.'/guidelines/core.blade.php'));

    expect($rendered)->not->toContain('@verbatim')
        ->and($rendered)->not->toContain('@endverbatim')
        ->and($rendered)->toContain('<code-snippet name="Store, load and read" lang="php">')
        ->and($rendered)->toContain("Config::dynamic('branch-12')->load(); // < branch-12, loaded last, wins")
        ->and($rendered)->toContain("Config::dynamic(\$branch)->set('services.mailgun', ['domain' => 'branch.example.com']);")
        ->and($rendered)->toContain("\$scope->get('mail.from.address', 'fallback@example.com');")
        ->and($rendered)->toContain('DynamicConfig::withoutEvents(fn () => ...)')
        ->and($rendered)->toContain('`dynamic-config-development`')
        ->and(substr_count($rendered, '<code-snippet name='))->toBe(2);
});

it('has skills whose frontmatter matches their folder', function () {
    $skills = glob(DYNAMIC_CONFIG_BOOST_ROOT.'/skills/*/SKILL.md') ?: [];
    expect(array_map(fn (string $path): string => basename(dirname($path)), $skills))->toBe(['dynamic-config-development']);

    foreach ($skills as $path) {
        $contents = str_replace("\r\n", "\n", (string) file_get_contents($path));
        expect(preg_match('/\A---\n(.*?)\n---\n/s', $contents, $match))->toBe(1);

        $fields = [];

        foreach (explode("\n", $match[1]) as $line) {
            if (preg_match('/^([a-z]+):\s*(.+)$/', $line, $field) === 1) {
                $fields[$field[1]] = $field[2];
            }
        }

        expect($fields['name'] ?? null)->toBe(basename(dirname($path)))
            ->and(trim($fields['description'] ?? ''))->not->toBe('');
    }
});

it('ships the boost resources in the package archive', function () {
    $attributes = (string) file_get_contents(__DIR__.'/../../.gitattributes');

    expect($attributes)->not->toContain('/resources');
});
