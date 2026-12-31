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

namespace Blockberg\Media\Symfony\Tests\Support;

use Blockberg\Media\Config;
use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Symfony\BlockbergMediaBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * A small application: FrameworkBundle, SecurityBundle with two in-memory users and a firewall, a voter, and the
 * bundle. Its settings come from `$settings`, so each test builds the application it needs.
 *
 * @phpstan-type Settings array{folder: string, url: string, access: ?string, options: array<string, mixed>, deniedPermissions: list<string>, deniedFolders: list<string>, listen: bool, userFolders: bool, protect: bool, prefix: string, floes: list<array{string, ?int, bool}>, resize: ?array{int, int}, keepsUsedFiles: bool}
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** @param Settings $settings */
    public function __construct(private readonly array $settings)
    {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new BlockbergMediaBundle();
    }

    public function getProjectDir(): string
    {
        return $this->settings['folder'] . '/project';
    }

    public function getCacheDir(): string
    {
        return $this->settings['folder'] . '/cache/' . md5(serialize($this->settings));
    }

    public function getLogDir(): string
    {
        return $this->settings['folder'] . '/log';
    }

    protected function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $settings = $this->settings;
        $container->extension('framework', [
            'secret' => 'test-secret',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        ]);
        $container->extension('security', [
            'password_hashers' => ['Symfony\Component\Security\Core\User\InMemoryUser' => 'plaintext'],
            'providers' => ['users' => ['memory' => ['users' => [
                'alice' => ['password' => 'x', 'roles' => ['ROLE_EDITOR']],
                'bob' => ['password' => 'x', 'roles' => ['ROLE_EDITOR']],
            ]]]],
            'firewalls' => ['main' => ['provider' => 'users', 'http_basic' => ['realm' => 'test']]],
            'access_control' => $settings['protect'] ? [['path' => '^/', 'roles' => 'IS_AUTHENTICATED_FULLY']] : [],
        ]);
        $container->extension('blockberg_media', [
            'folder' => $settings['folder'] . '/media',
            'url' => $settings['url'],
            'access' => $settings['access'],
            'options' => $settings['options'],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(TokenController::class)->args([service('security.csrf.token_manager')])->public()->tag('controller.service_arguments');
        $services->set(MediaVoter::class)
            ->args([$settings['deniedPermissions'], $settings['deniedFolders']])
            ->tag('security.voter');

        if ($settings['listen']) {
            foreach (['FileUploaded', 'ItemMoved', 'ItemDeleted'] as $event) {
                $services->set(EventLog::class . $event, EventLog::class)
                    ->tag('kernel.event_listener', ['event' => 'Blockberg\Media\Event\\' . $event]);
            }
        }

        // Floes: the text each one adds to the name, its priority on the tag (none: no tag of ours) and whether it is
        // autoconfigured, which is how an application finds its floes.
        foreach ($settings['floes'] as $index => [$suffix, $priority, $autoconfigure]) {
            $floe = $services->set('test.floe.' . $index, AppendNames::class)->args([$suffix]);
            if ($autoconfigure) {
                $floe->autoconfigure();
            }
            if ($priority !== null) {
                $floe->tag('blockberg_media.floe', ['priority' => $priority]);
            }
        }

        // As docs/floes.md says for a floe of the library that needs values.
        if ($settings['resize'] !== null) {
            $services->set(ResizeImages::class)->args($settings['resize'])->autoconfigure();
        }

        if ($settings['keepsUsedFiles']) {
            $services->set(KeepsUsedFiles::class)->args([service('security.token_storage')])->autoconfigure();
        }

        if ($settings['userFolders']) {
            $services->set(Config::class)
                ->factory([UserFolderConfig::class, 'create'])
                ->share(false)
                ->args([service('security.token_storage'), $settings['folder'] . '/users']);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('test_token', '/test-token')->controller(TokenController::class);
        $import = $routes->import('@BlockbergMediaBundle/config/routes.php');
        if ($this->settings['prefix'] !== '') {
            $import->prefix($this->settings['prefix']);
        }
    }
}
