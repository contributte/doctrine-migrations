<?php declare(strict_types = 1);

namespace Nettrine\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ConnectionRegistryConnection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\EntityManager\ManagerRegistryEntityManager;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\MigrationFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ConnectionRegistry;
use Doctrine\Persistence\ManagerRegistry;
use Nette\DI\Container;
use Nette\DI\MissingServiceException;
use Nettrine\Migrations\Exceptions\LogicalException;
use Nettrine\Migrations\Migration\MigrationFactoryDecorator;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class DependencyFactoryCreator
{

	/**
	 * @param array<string, string>|null $connectionManagers Connection name => manager name, null if not known at compile time
	 */
	public static function create(
		Container $container,
		Configuration $configuration,
		?ConnectionRegistry $connectionRegistry = null,
		?ManagerRegistry $managerRegistry = null,
		?LoggerInterface $logger = null,
		?array $connectionManagers = null
	): DependencyFactory
	{
		$logger ??= new NullLogger();
		$managerName = null;

		// Migrations have to run on the configured connection, not on the connection of the default manager
		if ($managerRegistry !== null && $configuration->getConnectionName() !== null && $configuration->getEntityManagerName() === null) {
			$connectionRegistry ??= $managerRegistry;
			$managerName = $connectionManagers !== null
				? $connectionManagers[$configuration->getConnectionName()] ?? null
				: self::findManagerName($managerRegistry, $configuration->getConnectionName());

			if ($managerName === null) {
				$managerRegistry = null;
			}
		}

		if ($managerRegistry !== null) {
			$dependencyFactory = DependencyFactory::fromEntityManager(
				new ExistingConfiguration($configuration),
				ManagerRegistryEntityManager::withSimpleDefault($managerRegistry, $managerName),
				$logger
			);
		} elseif ($connectionRegistry !== null) {
			$dependencyFactory = DependencyFactory::fromConnection(
				new ExistingConfiguration($configuration),
				ConnectionRegistryConnection::withSimpleDefault($connectionRegistry),
				$logger
			);
		} else {
			if ($configuration->getConnectionName() !== null) {
				throw new LogicalException('Named connection requires ConnectionRegistry or ManagerRegistry (e.g. nettrine/orm).');
			}

			try {
				$connection = $container->getByType(Connection::class, false);
			} catch (MissingServiceException) {
				throw new LogicalException('Multiple DBAL connections found, provide ConnectionRegistry or ManagerRegistry (e.g. nettrine/orm).');
			}

			if ($connection === null) {
				throw new LogicalException('You must provide either ManagerRegistry, ConnectionRegistry or Connection.');
			}

			$dependencyFactory = DependencyFactory::fromConnection(
				new ExistingConfiguration($configuration),
				new ExistingConnection($connection),
				$logger
			);
		}

		$migrationFactory = new class ($dependencyFactory) implements MigrationFactory {

			public function __construct(
				private DependencyFactory $dependencyFactory
			)
			{
			}

			public function createVersion(string $migrationClassName): AbstractMigration
			{
				$migration = new $migrationClassName(
					$this->dependencyFactory->getConnection(),
					$this->dependencyFactory->getLogger()
				);

				assert($migration instanceof AbstractMigration);

				return $migration;
			}

		};

		$dependencyFactory->setService(MigrationFactory::class, new MigrationFactoryDecorator($container, $migrationFactory));

		return $dependencyFactory;
	}

	/**
	 * Fallback for foreign registries, creates managers and their connections.
	 */
	private static function findManagerName(ManagerRegistry $managerRegistry, string $connectionName): ?string
	{
		$connection = $managerRegistry->getConnection($connectionName);
		$defaultName = $managerRegistry->getDefaultManagerName();

		foreach (array_unique([$defaultName, ...array_keys($managerRegistry->getManagerNames())]) as $name) {
			$manager = $managerRegistry->getManager($name);

			if ($manager instanceof EntityManagerInterface && $manager->getConnection() === $connection) {
				return $name;
			}
		}

		return null;
	}

}
