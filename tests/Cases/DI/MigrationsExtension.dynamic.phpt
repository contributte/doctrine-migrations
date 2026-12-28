<?php declare(strict_types = 1);

namespace Tests\Cases\Unit\DI;

use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\DependencyFactory;
use Nette\DI\Compiler;
use Nette\DI\InvalidConfigurationException;
use Nettrine\Migrations\DI\MigrationsExtension;
use Tester\Assert;
use Tests\Mocks\DummyOrmExtension;

require_once __DIR__ . '/../../bootstrap.php';

// Connection and manager from dynamic parameters
$cases = [
	[['connection' => '%env.CONNECTION%'], ['CONNECTION' => 'second'], 'second', true],
	[['connection' => '%env.CONNECTION%'], ['CONNECTION' => 'standalone'], 'standalone', false],
	[['manager' => '%env.MANAGER%'], ['MANAGER' => 'second'], 'second', true],
	[['connection' => '%env.CONNECTION%', 'manager' => '%env.MANAGER%'], ['CONNECTION' => 'standalone', 'MANAGER' => 'second'], 'second', true],
];

foreach ($cases as [$configuration, $env, $connectionName, $hasManager]) {
	Toolkit::test(function () use ($configuration, $env, $connectionName, $hasManager): void {
		$container = ContainerBuilder::of()
			->withCompiler(function (Compiler $compiler) use ($configuration): void {
				$compiler->addExtension('orm', new DummyOrmExtension());
				$compiler->addExtension('migrations', new MigrationsExtension());
				$compiler->addConfig([
					'migrations' => ['directories' => ['App\Domain' => '/root/migrations']] + $configuration,
				]);
			})
			->buildWith(['env' => $env]);
		$container->initialize();

		/** @var Configuration $migrationsConfiguration */
		$migrationsConfiguration = $container->getByType(Configuration::class);
		Assert::same($env['CONNECTION'] ?? null, $migrationsConfiguration->getConnectionName());
		Assert::same($env['MANAGER'] ?? null, $migrationsConfiguration->getEntityManagerName());

		/** @var DependencyFactory $dependencyFactory */
		$dependencyFactory = $container->getByType(DependencyFactory::class);
		Assert::same($container->getService('connection.' . $connectionName), $dependencyFactory->getConnection());
		Assert::same($hasManager, $dependencyFactory->hasEntityManager());
	});
}

// Invalid static values
foreach (['connection', 'manager'] as $option) {
	Toolkit::test(function () use ($option): void {
		Assert::exception(function () use ($option): void {
			ContainerBuilder::of()
				->withCompiler(function (Compiler $compiler) use ($option): void {
					$compiler->addExtension('migrations', new MigrationsExtension());
					$compiler->addConfig([
						'migrations' => [
							'directories' => ['App\Domain' => '/root/migrations'],
							$option => ['second'],
						],
					]);
				})
				->build();
		}, InvalidConfigurationException::class, sprintf('%%a%%%s%%a%%expects to be string%%a%%', $option));
	});
}
