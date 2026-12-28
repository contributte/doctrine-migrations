<?php declare(strict_types = 1);

namespace Tests\Cases\Unit\DI;

use Contributte\Tester\Environment;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Tools\Console\Command\DoctrineCommand;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nettrine\Migrations\DI\MigrationsExtension;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;
use Tests\Mocks\DummyOrmExtension;
use Tests\Toolkit\Tests;

require_once __DIR__ . '/../../bootstrap.php';

$createContainer = static fn (array $configuration, DummyOrmExtension $ormExtension): Container => ContainerBuilder::of()
	->withCompiler(function (Compiler $compiler) use ($configuration, $ormExtension): void {
		$compiler->addExtension('orm', $ormExtension);
		$compiler->addExtension('migrations', new MigrationsExtension());
		$compiler->addConfig([
			'migrations' => $configuration + [
				'directories' => ['Tests\Fixtures\Migrations' => Tests::APP_PATH . '/Fixtures/Migrations'],
			],
		]);
	})
	->build();

$getCommand = static function (Container $container, string $name): DoctrineCommand {
	$command = $container->getService(sprintf('migrations.%sCommand', $name));
	assert($command instanceof DoctrineCommand);

	return $command;
};

$getTables = static function (Container $container, string $connectionName): array {
	/** @var Connection $connection */
	$connection = $container->getService('connection.' . $connectionName);

	return $connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name");
};

// Migrations are executed only in the configured database
$cases = [
	[[], 'default'],
	[['connection' => 'default'], 'default'],
	[['connection' => 'second'], 'second'],
	[['connection' => 'standalone'], 'standalone'],
	[['manager' => 'second'], 'second'],
	[['connection' => 'standalone', 'manager' => 'second'], 'second'],
];

foreach ($cases as [$configuration, $connectionName]) {
	Toolkit::test(function () use ($createContainer, $getCommand, $getTables, $configuration, $connectionName): void {
		$container = $createContainer($configuration, new DummyOrmExtension());

		$tester = new CommandTester($getCommand($container, 'migrate'));
		Assert::same(0, $tester->execute([], ['interactive' => false]));

		foreach (['default', 'second', 'standalone'] as $name) {
			Assert::same($name === $connectionName ? ['doctrine_migrations', 'invoice'] : [], $getTables($container, $name));
		}

		// Executed migration is stored in the same database
		Assert::same(0, $tester->execute([], ['interactive' => false]));
		Assert::contains('Already at the latest version', $tester->getDisplay());
	});
}

// Migrations are executed when default database is unreachable
Toolkit::test(function () use ($createContainer, $getCommand, $getTables): void {
	$container = $createContainer(['connection' => 'second'], new DummyOrmExtension(unreachable: ['default']));

	$tester = new CommandTester($getCommand($container, 'migrate'));

	Assert::same(0, $tester->execute([], ['interactive' => false]));
	Assert::same(['doctrine_migrations', 'invoice'], $getTables($container, 'second'));
});

// Commands which do not need database work with unreachable database
foreach ([[], ['connection' => 'default'], ['connection' => 'standalone'], ['manager' => 'second']] as $configuration) {
	Toolkit::test(function () use ($createContainer, $getCommand, $configuration): void {
		$directory = Environment::getTestDir() . '/' . md5(serialize($configuration));
		mkdir($directory);

		$container = $createContainer(
			$configuration + ['directories' => ['App\Migrations' => $directory]],
			new DummyOrmExtension(unreachable: ['default', 'second', 'standalone'])
		);

		$application = new Application();
		$application->setAutoExit(false);

		foreach ($container->findByType(DoctrineCommand::class) as $name) {
			$command = $container->getService($name);
			assert($command instanceof DoctrineCommand);
			$application->addCommands([$command]);
		}

		$tester = new ApplicationTester($application);

		Assert::same(0, $tester->run(['command' => 'list']));
		Assert::contains('migrations:migrate', $tester->getDisplay());

		$tester = new CommandTester($getCommand($container, 'generate'));

		Assert::same(0, $tester->execute([], ['interactive' => false]));
		Assert::count(1, (array) glob($directory . '/Version*.php'));

		Assert::exception(
			fn () => (new CommandTester($getCommand($container, 'migrate')))->execute([], ['interactive' => false]),
			RuntimeException::class,
			'Connection refused'
		);
	});
}
