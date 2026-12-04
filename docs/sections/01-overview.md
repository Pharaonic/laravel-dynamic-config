:::badges
- Laravel Package {color=blue}
- {release.label} {color=green}
- {package.license} License {color=purple}
- AI Ready {color=violet}
:::

# Laravel Dynamic Config

Laravel Dynamic Config stores configuration values in a database table and merges them into Laravel's own config repository when you ask it to. Values live in a global scope or in named scopes such as a company or a branch. `Config::dynamic()->load()` applies one scope, and you keep reading the result with `config()` and `Config::get()`.

The whole mental model fits in three lines:

```php no-copy
Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com'); // persist
Config::dynamic('branch-12')->load();                                         // apply
config('mail.from.address');                                                  // read
```

:::success AI Ready
Laravel Dynamic Config ships Laravel Boost resources: a guideline loaded in every session, which Boost 1 installs on Laravel 10, and a `dynamic-config-development` skill for Boost 2. Run `php artisan boost:install` and Claude Code, Cursor, Codex, Copilot or Gemini CLI write correct dynamic config code. See [AI Ready](#ai-ready).
:::

:::features
### Native Config API {icon="laravel"}
A dynamic macro on Laravel's Config facade, with no extra facade and no custom getter for the final value.

### Global and Named Scopes {icon="grid"}
Store values globally, per identifier or per Eloquent model, such as a company, a branch or a tenant.

### Explicit Layering {icon="switch"}
Each load applies one scope, and the scope you load last wins.

### Safe Merging {icon="code-brackets"}
A nested key or an associative array overrides its target and keeps its siblings.

### Typed Values {icon="badge-check"}
Null, booleans, integers, floats, strings and arrays come back with their original types.

### Cached Scopes {icon="bolt"}
One cache entry per scope, forgotten whenever that scope is written and again when its transaction commits or rolls back.

### AI Ready {icon="bot"}
Laravel Boost guideline and skill included, so php artisan boost:install teaches your coding agent the package.
:::

:::info Quick Tip
Nothing is loaded automatically. Load the scopes you need where your request or job starts, in the order you want them to win.
:::
