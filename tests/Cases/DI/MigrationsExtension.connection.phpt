<?php declare(strict_types = 1);

namespace Tests\Cases\Unit\DI;

use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Contributte\Tester\Utils\Neonkit;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Nette\DI\Compiler;
use Nettrine\Migrations\DI\MigrationsExtension;
use Tester\Assert;
use Tests\Mocks\DummyManagerRegistry;
use Tests\Mocks\DummyOrmExtension;
use Tests\Mocks\NamedConnectionRegistry;

require_once __DIR__ . '/../../bootstrap.php';

// Named connection selects manager with this connection
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: second
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var DummyManagerRegistry $registry */
	$registry = $container->getByType(DummyManagerRegistry::class);

	Assert::same($registry->getConnection('second'), $dependencyFactory->getConnection());
	Assert::true($dependencyFactory->hasEntityManager());
});

// Named connection without manager
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: standalone
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var DummyManagerRegistry $registry */
	$registry = $container->getByType(DummyManagerRegistry::class);

	Assert::same($registry->getConnection('standalone'), $dependencyFactory->getConnection());
	Assert::false($dependencyFactory->hasEntityManager());
});

// Named manager
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					manager: second
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var DummyManagerRegistry $registry */
	$registry = $container->getByType(DummyManagerRegistry::class);

	Assert::same($registry->getConnection('second'), $dependencyFactory->getConnection());
	Assert::true($dependencyFactory->hasEntityManager());
});

// Manager has precedence over connection
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: standalone
					manager: second
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var DummyManagerRegistry $registry */
	$registry = $container->getByType(DummyManagerRegistry::class);

	Assert::same($registry->getConnection('second'), $dependencyFactory->getConnection());
	Assert::true($dependencyFactory->hasEntityManager());
});

// Default manager
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					allOrNothing: false
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var DummyManagerRegistry $registry */
	$registry = $container->getByType(DummyManagerRegistry::class);

	Assert::same($registry->getConnection('default'), $dependencyFactory->getConnection());
	Assert::true($dependencyFactory->hasEntityManager());
});

// Unknown connection
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: unknown
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	Assert::exception(
		fn () => $container->getByType(DependencyFactory::class),
		InvalidArgumentException::class,
		'Doctrine ORM Connection named "unknown" does not exist.'
	);
});

// Unknown manager
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					manager: unknown
				services:
					- Tests\Mocks\DummyManagerRegistry
			'));
		})
		->build();

	Assert::exception(
		fn () => $container->getByType(DependencyFactory::class)->getConnection(),
		InvalidArgumentException::class,
		'Doctrine ORM Manager named "unknown" does not exist.'
	);
});

// Named connection with only ConnectionRegistry
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: second
				services:
					- Tests\Mocks\NamedConnectionRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var NamedConnectionRegistry $registry */
	$registry = $container->getByType(NamedConnectionRegistry::class);

	Assert::same($registry->getConnection('second'), $dependencyFactory->getConnection());
	Assert::notSame($registry->getConnection(), $dependencyFactory->getConnection());
	Assert::false($dependencyFactory->hasEntityManager());
});

// Manager is found at compile time, managers and connections are not created
$cases = [
	// Configuration, expected connection, expected manager, extension
	[[], 'default', 'manager.default', new DummyOrmExtension()],
	[['connection' => 'default'], 'default', 'manager.default', new DummyOrmExtension()],
	[['connection' => 'second'], 'second', 'manager.second', new DummyOrmExtension()],
	[['connection' => 'standalone'], 'standalone', null, new DummyOrmExtension()],
	[['manager' => 'second'], 'second', 'manager.second', new DummyOrmExtension()],
	[['connection' => 'standalone', 'manager' => 'second'], 'second', 'manager.second', new DummyOrmExtension()],
	// Service references
	[['connection' => 'second'], 'second', 'manager.second', new DummyOrmExtension(references: true)],
	// Decorated managers
	[['connection' => 'second'], 'second', 'decorator.second', new DummyOrmExtension(decorated: true)],
	// More managers with the same connection
	[['connection' => 'second'], 'second', 'manager.default', new DummyOrmExtension(['reports' => 'second', 'default' => 'second', 'audit' => 'second'])],
	[['connection' => 'second'], 'second', 'manager.reports', new DummyOrmExtension(['reports' => 'second', 'audit' => 'second', 'default' => 'default'])],
];

foreach ($cases as [$configuration, $connectionName, $manager, $ormExtension]) {
	Toolkit::test(function () use ($configuration, $connectionName, $manager, $ormExtension): void {
		$container = ContainerBuilder::of()
			->withCompiler(function (Compiler $compiler) use ($configuration, $ormExtension): void {
				$compiler->addExtension('migrations', new MigrationsExtension());
				$compiler->addExtension('orm', $ormExtension);
				$compiler->addConfig([
					'migrations' => ['directories' => ['App\Domain' => '/root/migrations']] + $configuration,
				]);
			})
			->build();

		/** @var DependencyFactory $dependencyFactory */
		$dependencyFactory = $container->getByType(DependencyFactory::class);

		foreach ([...$container->findByType(Connection::class), ...$container->findByType(EntityManagerInterface::class)] as $service) {
			Assert::false($container->isCreated($service));
		}

		Assert::same($container->getService('connection.' . $connectionName), $dependencyFactory->getConnection());
		Assert::same($manager !== null, $dependencyFactory->hasEntityManager());

		if ($manager !== null) {
			Assert::same($container->getService($manager), $dependencyFactory->getEntityManager());
		}

		foreach (array_diff(['default', 'second', 'standalone'], [$connectionName]) as $name) {
			Assert::false($container->isCreated('connection.' . $name));
		}
	});
}

// Unknown connection with managers known at compile time
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('orm', new DummyOrmExtension());
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig([
				'migrations' => [
					'directories' => ['App\Domain' => '/root/migrations'],
					'connection' => 'unknown',
				],
			]);
		})
		->build();

	Assert::exception(
		fn () => $container->getByType(DependencyFactory::class)->getConnection(),
		InvalidArgumentException::class,
		'Doctrine ORM Connection named "unknown" does not exist.'
	);
});

// Manager created by custom factory is found at runtime
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: second
				services:
					registry: Tests\Mocks\DummyManagerRegistry
					manager:
						factory: @registry::getManager(second)
						type: Doctrine\ORM\EntityManagerInterface
						tags: [nettrine.orm.manager: [name: second]]
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);

	Assert::same($container->getService('manager'), $dependencyFactory->getEntityManager());
});

// Connection without manager if registry is autowired only as ManagerRegistry
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: standalone
				services:
					registry:
						factory: Tests\Mocks\DummyManagerRegistry
						autowired: Doctrine\Persistence\ManagerRegistry
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);
	/** @var DummyManagerRegistry $registry */
	$registry = $container->getService('registry');

	Assert::same($registry->getConnection('standalone'), $dependencyFactory->getConnection());
	Assert::false($dependencyFactory->hasEntityManager());
});

// Default manager is preferred if managers are not known at compile time
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('migrations', new MigrationsExtension());
			$compiler->addConfig(Neonkit::load('
				migrations:
					directories:
						App\Domain: /root/migrations
					connection: main
				services:
					connection: Tests\Mocks\ContainerManagerRegistry::createConnection
					reports: Tests\Mocks\ContainerManagerRegistry::createManager(@connection)
					manager: Tests\Mocks\ContainerManagerRegistry::createManager(@connection)
					- Tests\Mocks\ContainerManagerRegistry(
						connections: [main: connection]
						managers: [reports: reports, default: manager]
					)
			'));
		})
		->build();

	/** @var DependencyFactory $dependencyFactory */
	$dependencyFactory = $container->getByType(DependencyFactory::class);

	Assert::same($container->getService('manager'), $dependencyFactory->getEntityManager());
});
