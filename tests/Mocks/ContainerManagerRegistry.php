<?php declare(strict_types = 1);

namespace Tests\Mocks;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\AbstractManagerRegistry;
use Doctrine\Persistence\Proxy;
use Mockery;
use Nette\DI\Container;
use RuntimeException;

/**
 * Creates connections and managers lazily as nettrine/orm does.
 */
final class ContainerManagerRegistry extends AbstractManagerRegistry
{

	/**
	 * @param array<string, string> $connections
	 * @param array<string, string> $managers
	 */
	public function __construct(private Container $container, array $connections, array $managers)
	{
		parent::__construct('ORM', $connections, $managers, 'default', 'default', Proxy::class);
	}

	public static function createConnection(): Connection
	{
		return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
	}

	/**
	 * Fails as Nettrine\DBAL\ConnectionFactory, which connects to detect version of the database.
	 */
	public static function createUnreachableConnection(): Connection
	{
		throw new RuntimeException('Connection refused');
	}

	public static function createManager(Connection $connection): EntityManagerInterface
	{
		$manager = Mockery::mock(EntityManagerInterface::class);
		$manager->shouldReceive('getConnection')->andReturn($connection);
		$manager->shouldReceive('getEventManager')->andReturn(new EventManager());

		return $manager;
	}

	protected function getService(string $name): object
	{
		return $this->container->getService($name);
	}

	protected function resetService(string $name): void
	{
		// Not needed
	}

}
