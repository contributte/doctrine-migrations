<?php declare(strict_types = 1);

namespace Tests\Mocks;

use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\Reference;

/**
 * Registers connections "default", "second" and "standalone" and managers as nettrine/dbal and nettrine/orm do.
 */
final class DummyOrmExtension extends CompilerExtension
{

	/**
	 * @param array<string, string> $managers manager name => connection name
	 * @param string[] $unreachable names of connections with unreachable database
	 */
	public function __construct(
		private array $managers = ['default' => 'default', 'second' => 'second'],
		private array $unreachable = [],
		private bool $decorated = false,
		private bool $references = false,
	)
	{
	}

	public function loadConfiguration(): void
	{
		$builder = $this->getContainerBuilder();
		$connections = $managers = [];

		foreach (['default', 'second', 'standalone'] as $name) {
			$connections[$name] = 'connection.' . $name;
			$builder->addDefinition($connections[$name])
				->setFactory(ContainerManagerRegistry::class . (in_array($name, $this->unreachable, true) ? '::createUnreachableConnection' : '::createConnection'))
				->addTag('nettrine.dbal.connection', ['name' => $name])
				->setAutowired(false);
		}

		foreach ($this->managers as $name => $connectionName) {
			$managers[$name] = 'manager.' . $name;
			$connection = $connections[$connectionName];
			$manager = $builder->addDefinition($managers[$name])
				->setFactory(ContainerManagerRegistry::class . '::createManager', [$this->references ? new Reference($connection) : $builder->getDefinition($connection)])
				->addTag('nettrine.orm.manager', ['name' => $name])
				->setAutowired(false);

			if ($this->decorated) {
				$managers[$name] = 'decorator.' . $name;
				$builder->addDefinition($managers[$name])
					->setFactory(DummyEntityManagerDecorator::class, [$manager])
					->addTag('nettrine.orm.manager.decorator', ['name' => $name])
					->setAutowired(false);
			}
		}

		$builder->addDefinition('registry')
			->setFactory(ContainerManagerRegistry::class, ['@container', $connections, $managers]);
	}

}
