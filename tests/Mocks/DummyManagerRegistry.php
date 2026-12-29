<?php declare(strict_types = 1);

namespace Tests\Mocks;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\AbstractManagerRegistry;
use Doctrine\Persistence\Proxy;
use Mockery;

/**
 * Managers "default" and "second" use connections of the same name, connection "standalone" has no manager.
 */
final class DummyManagerRegistry extends AbstractManagerRegistry
{

	/** @var array<string, object> */
	private array $services = [];

	public function __construct()
	{
		foreach (['default', 'second', 'standalone'] as $name) {
			$this->services['connection.' . $name] = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		}

		foreach (['default', 'second'] as $name) {
			$manager = Mockery::mock(EntityManagerInterface::class);
			$manager->shouldReceive('getConnection')->andReturn($this->services['connection.' . $name]);
			$this->services['manager.' . $name] = $manager;
		}

		parent::__construct(
			'ORM',
			['default' => 'connection.default', 'second' => 'connection.second', 'standalone' => 'connection.standalone'],
			['default' => 'manager.default', 'second' => 'manager.second'],
			'default',
			'default',
			Proxy::class
		);
	}

	protected function getService(string $name): object
	{
		return $this->services[$name];
	}

	protected function resetService(string $name): void
	{
		// Not needed
	}

}
