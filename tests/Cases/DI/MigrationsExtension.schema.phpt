<?php declare(strict_types = 1);

namespace Tests\Cases\Unit\DI;

use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Doctrine\Migrations\DependencyFactory;
use Nette\DI\Compiler;
use Nette\DI\Definitions\Statement;
use Nette\DI\InvalidConfigurationException;
use Nettrine\Migrations\DI\MigrationsExtension;
use Tester\Assert;
use Tests\Mocks\DummyLogger;
use Tests\Mocks\NamedConnectionRegistry;

require_once __DIR__ . '/../../bootstrap.php';

// Invalid services
foreach (['logger', 'migrationFactory', 'comparator'] as $option) {
	foreach (['number' => 123, 'boolean' => true, 'list' => ['Logger'], 'missing class' => 'App\MissingLogger'] as $value) {
		Toolkit::test(function () use ($option, $value): void {
			Assert::exception(function () use ($option, $value): void {
				ContainerBuilder::of()
					->withCompiler(function (Compiler $compiler) use ($option, $value): void {
						$compiler->addExtension('migrations', new MigrationsExtension());
						$compiler->addConfig([
							'migrations' => [
								'directories' => ['App\Domain' => '/root/migrations'],
								$option => $value,
							],
						]);
					})
					->build();
			}, InvalidConfigurationException::class, sprintf('%%a%%migrations%%a%%%s%%a%%', $option));
		});
	}
}

// Valid services
foreach ([DummyLogger::class, '@customLogger', new Statement(DummyLogger::class)] as $logger) {
	Toolkit::test(function () use ($logger): void {
		$container = ContainerBuilder::of()
			->withCompiler(function (Compiler $compiler) use ($logger): void {
				$compiler->addExtension('migrations', new MigrationsExtension());
				$compiler->addConfig([
					'migrations' => [
						'directories' => ['App\Domain' => '/root/migrations'],
						'logger' => $logger,
					],
					'services' => [
						'customLogger' => DummyLogger::class,
						'registry' => NamedConnectionRegistry::class,
					],
				]);
			})
			->build();

		Assert::type(DependencyFactory::class, $container->getByType(DependencyFactory::class));
	});
}
