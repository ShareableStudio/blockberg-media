# Laravel, Symfony and Yii3

A package for each connects the library to the sign-in, the permissions, the session and the events of the framework.
They support the newest version only: Laravel 13, Symfony 8 and Yii3, on PHP 8.4 or later.

Every page then loads the picker from the route of the library, and uses it as in [plain PHP](picker.md).

## Laravel

```
composer require blockberg/media-laravel
php artisan storage:link
```

Say who may use it, for example in `AppServiceProvider::boot()`. Until then everything is refused:

```php
Gate::define('blockberg-media', fn (User $user, Permission $permission, StoragePath $path): bool => $user->is_editor);
```

```blade
<script src="{{ route('blockberg-media', ['r' => 'picker.js']) }}"></script>
```

- `php artisan vendor:publish --tag=blockberg-media-config` writes `config/blockberg-media.php`: address,
  middlewares, folder and [the other options](configuration.md)
- Files go to `storage/app/public/media`
- Listen to `Blockberg\Media\Event\FileUploaded` and the others as to any event of Laravel

## Symfony

```
composer require blockberg/media-symfony
```

```php
// config/bundles.php
Blockberg\Media\Symfony\BlockbergMediaBundle::class => ['all' => true],
```

```yaml
# config/routes/blockberg_media.yaml
blockberg_media:
    resource: '@BlockbergMediaBundle/config/routes.php'
    prefix: /admin
```

```yaml
# config/packages/blockberg_media.yaml
blockberg_media:
    access: ROLE_EDITOR
    folder: '%kernel.project_dir%/public/uploads'
    url: /uploads
    options:
        slugNames: true
```

```twig
<script src="{{ path('blockberg_media', { r: 'picker.js' }) }}"></script>
```

- Without `access` everything is refused. It is a role, or any attribute: a voter gets a
  `Blockberg\Media\Symfony\MediaAccess` with the permission and the path
- The route has to be behind the firewall that knows the user

## Yii3

```
composer require blockberg/media-yii3
```

```php
// config/common/params.php
'blockberg/media-yii3' => [
    'permission' => 'manageMedia',
    'folder' => '@public/uploads',
    'url' => '@baseUrl/uploads',
],
```

- The configuration is merged by `yiisoft/config`. The route is named `blockberg/media`, at `/blockberg-media`
- Without `permission` everything is refused. It is asked with `CurrentUser::can()`; a rule gets the parameters
  `permission` and `path`
- The session middleware has to run before the route

On nginx, add [the rule for the media folder](security.md#nginx) with its address, such as `/storage/media/`.

## Your own look

`styles`, `title`, `logo` and `locale` of [theming](theming.md) go into `options`, as texts and lists. That also works
with `php artisan config:cache`:

```php
'options' => [
    'styles' => ['/css/media-theme.css'],
    'title' => 'Our pictures',
],
```

Write the path from the root of the site. `asset()` in Laravel gives a full address, which is refused, and Yii3 does not
resolve an alias such as `@baseUrl` in `options`.

## A folder for each user

In Laravel, bind `Blockberg\Media\Config` yourself:

```php
$this->app->bind(Config::class, fn (): Config => new Config(
    folder: storage_path('app/public/media/' . auth()->id()),
    url: '/storage/media/' . auth()->id(),
    access: fn (): bool => auth()->check(),
    csrf: new SessionToken(session()->driver()),
));
```

In Symfony, define the service `Blockberg\Media\Config` with a factory of your own and `shared: false`. In Yii3, define
`Blockberg\Media\Yii3\ConfigFactory` with a class of your own.
