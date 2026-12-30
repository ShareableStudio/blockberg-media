<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Media\Yii3\Tests\Support;

use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Access\AccessCheckerInterface;
use Yiisoft\Auth\IdentityRepositoryInterface;
use Yiisoft\Config\Config;
use Yiisoft\Config\ConfigPaths;
use Yiisoft\Config\Modifier\RecursiveMerge;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Di\Container;
use Yiisoft\Di\ContainerConfig;
use Yiisoft\Di\StateResetter;
use Yiisoft\Router\Group;
use Yiisoft\Router\Middleware\Router;
use Yiisoft\Router\RouteCollection;
use Yiisoft\Router\RouteCollectionInterface;
use Yiisoft\Router\RouteCollectorInterface;
use Yiisoft\Session\SessionInterface;
use Yiisoft\Test\Support\EventDispatcher\SimpleEventDispatcher;
use Yiisoft\User\CurrentUser;

/**
 * A Yii3 application made of the package's own config files, merged by yiisoft/config as an installed application
 * would, a real container, the FastRoute router, a real CurrentUser and a real CSRF token on an in-memory session.
 * Only the user table, the permission rules and the session store are stand-ins.
 */
final class YiiApp
{
    public const PATH = '/blockberg-media';

    public readonly string $root;
    public readonly ContainerInterface $container;
    public readonly RuleAccess $access;
    public readonly SimpleEventDispatcher $events;

    /**
     * @param array<string, mixed> $params Overrides of the params of the package (key "blockberg/media-yii3")
     * @param array<string, mixed>|\Closure(self): array<string, mixed> $definitions Definitions the application adds to the container;
     *     a closure gets the application, to know its folders
     * @param ?\Closure(string, array<string, mixed>, int|string|\Stringable|null): bool $rule
     */
    public function __construct(array $params = [], array|\Closure $definitions = [], ?\Closure $rule = null)
    {
        $this->root = sys_get_temp_dir() . '/blockberg-media-yii3-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/public/uploads', 0o777, true);
        $this->access = new RuleAccess($rule ?? static fn (): bool => true);
        $this->events = new SimpleEventDispatcher(static function (): void {
        });

        $definitions = $definitions instanceof \Closure ? $definitions($this) : $definitions;
        $config = $this->mergeConfig($params);
        $session = new ArraySession();
        $access = $this->access;
        $events = $this->events;

        $this->container = new Container(ContainerConfig::create()->withDefinitions([
            ...$config->get('di'),
            ...$config->get('di-web'),
            ResponseFactoryInterface::class => Psr17Factory::class,
            EventDispatcherInterface::class => $events,
            SessionInterface::class => $session,
            IdentityRepositoryInterface::class => Identities::class,
            AccessCheckerInterface::class => $access,
            CurrentUser::class => static fn (IdentityRepositoryInterface $identities): CurrentUser => (new CurrentUser($identities, $events))
                ->withSession($session)
                ->withAccessChecker($access),
            RouteCollectionInterface::class => static function (RouteCollectorInterface $collector) use ($config): RouteCollectionInterface {
                $collector->addRoute(Group::create()->routes(...$config->get('routes')));

                return new RouteCollection($collector);
            },
            ...$definitions,
        ]));
    }

    public function close(): void
    {
        self::remove($this->root);
    }

    public function media(): string
    {
        return $this->root . '/public/uploads';
    }

    public function user(): CurrentUser
    {
        return $this->container->get(CurrentUser::class);
    }

    public function signIn(string $id = '1'): void
    {
        $this->user()->login((new Identities())->findIdentity($id));
    }

    public function signOut(): void
    {
        $this->user()->logout();
    }

    /** What the application would put into a form: the token of the framework. */
    public function frameworkToken(): string
    {
        return $this->container->get(CsrfTokenInterface::class)->getValue();
    }

    /** The request goes through the router middleware, to the route the package registered. */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $notFound = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(404, [], 'no route');
            }
        };

        $response = $this->container->get(Router::class)->process($request, $notFound);
        // What a worker does after each request: services with a "reset" in their definition start clean.
        $this->container->get(StateResetter::class)->reset();

        return $response;
    }

    /** @param array<string, string> $query */
    public function get(string $route, array $query = [], string $path = self::PATH): ResponseInterface
    {
        return $this->handle((new ServerRequest('GET', $path))->withQueryParams(['r' => $route] + $query));
    }

    /** @param array<string, mixed> $body */
    public function postJson(string $route, array $body, ?string $token, string $path = self::PATH): ResponseInterface
    {
        $headers = ['Content-Type' => 'application/json'] + ($token === null ? [] : ['X-CSRF-Token' => $token]);

        return $this->handle((new ServerRequest('POST', $path, $headers, json_encode($body, JSON_THROW_ON_ERROR)))->withQueryParams(['r' => $route]));
    }

    /** @param array<string, mixed> $fields */
    public function postForm(string $route, array $fields, ?string $token, string $path = self::PATH): ResponseInterface
    {
        $headers = $token === null ? [] : ['X-CSRF-Token' => $token];

        return $this->handle((new ServerRequest('POST', $path, $headers))->withQueryParams(['r' => $route])->withParsedBody($fields));
    }

    /** @param array<string, mixed> $fields */
    public function upload(string $name, string $bytes, array $fields, ?string $token, string $path = self::PATH): ResponseInterface
    {
        $headers = $token === null ? [] : ['X-CSRF-Token' => $token];
        $file = new UploadedFile(Stream::create($bytes), strlen($bytes), UPLOAD_ERR_OK, $name);

        return $this->handle((new ServerRequest('POST', $path, $headers))
            ->withQueryParams(['r' => 'upload'])
            ->withParsedBody($fields)
            ->withUploadedFiles(['file' => $file]));
    }

    /** The token the screens get from "config". */
    public function token(): string
    {
        $answer = $this->get('config');
        if ($answer->getStatusCode() !== 200) {
            throw new \RuntimeException('config answered ' . $answer->getStatusCode());
        }

        return (string) json_decode((string) $answer->getBody(), true, 512, JSON_THROW_ON_ERROR)['csrfToken'];
    }

    /** @return array<string, mixed> */
    public static function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function putFile(string $path, string $bytes, ?string $folder = null): void
    {
        $file = ($folder ?? $this->media()) . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o777, true);
        }
        file_put_contents($file, $bytes);
    }

    /**
     * Every file and folder under a folder, with a checksum. The ".htaccess" that turns scripts off is left out: the
     * library writes it for the first request that is allowed.
     *
     * @return list<string>
     */
    public function tree(?string $folder = null): array
    {
        $folder ??= $this->media();
        $found = [];
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            if ($item->getFilename() === '.htaccess' && $item->getPath() === $folder) {
                continue;
            }
            $found[] = substr($item->getPathname(), strlen($folder) + 1) . ($item->isFile() ? ' ' . md5_file($item->getPathname()) : '');
        }
        sort($found);

        return $found;
    }

    /** @return list<array{string, string}> The permission and the path of each question the rule was asked */
    public function questions(): array
    {
        return array_map(
            static fn (array $asked): array => [$asked['parameters']['permission']->name, (string) $asked['parameters']['path']],
            $this->access->asked,
        );
    }

    /** @param array<string, mixed> $overrides */
    private function mergeConfig(array $overrides): Config
    {
        $package = dirname(__DIR__, 2);
        // A root with the package's three config files and params of this test. yiisoft/config reads it like the
        // root of an application, with the merge plan composer wrote for the package.
        $app = $this->root . '/app';
        mkdir($app . '/config', 0o777, true);
        $overrides = [
            'yiisoft/aliases' => ['aliases' => ['@public' => $this->root . '/public', '@baseUrl' => '/base']],
            'yiisoft/router-fastroute' => ['enableCache' => false],
            'blockberg/media-yii3' => $overrides,
        ];
        file_put_contents(
            $app . '/config/params.php',
            '<?php return \Yiisoft\Arrays\ArrayHelper::merge(require ' . var_export($package . '/config/params.php', true) . ', ' . var_export($overrides, true) . ');',
        );
        foreach (['di', 'routes'] as $file) {
            file_put_contents($app . '/config/' . $file . '.php', '<?php return require ' . var_export($package . '/config/' . $file . '.php', true) . ';');
        }
        copy($package . '/config/.merge-plan.php', $app . '/config/.merge-plan.php');

        symlink($package . '/vendor', $app . '/vendor');

        // Two vendor packages give the debug key of the params; an application merges them as yiisoft/yii-debug asks.
        return new Config(new ConfigPaths($app, 'config'), null, [RecursiveMerge::groups('params')]);
    }

    private static function remove(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($folder);
    }
}
