<?php declare(strict_types = 1);

namespace Tests\Mocks;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ConnectionRegistry;

/**
 * Registry of connections "default" and "second" without managers.
 */
final class NamedConnectionRegistry implements ConnectionRegistry
{

	/** @var array<string, Connection> */
	private array $connections = [];

	public function __construct()
	{
		foreach (['default', 'second'] as $name) {
			$this->connections[$name] = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		}
	}

	public function getDefaultConnectionName(): string
	{
		return 'default';
	}

	public function getConnection(?string $name = null): Connection
	{
		return $this->connections[$name ?? 'default'];
	}

	/**
	 * @return array<string, Connection>
	 */
	public function getConnections(): array
	{
		return $this->connections;
	}

	/**
	 * @return array<string, string>
	 */
	public function getConnectionNames(): array
	{
		return ['default' => 'default', 'second' => 'second'];
	}

}
