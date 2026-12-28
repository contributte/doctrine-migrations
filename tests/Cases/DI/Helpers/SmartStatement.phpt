<?php declare(strict_types = 1);

namespace Tests\Cases\Unit\DI\Helpers;

use Contributte\Tester\Toolkit;
use Nette\DI\Definitions\Reference;
use Nette\DI\Definitions\Statement;
use Nettrine\Migrations\DI\Helpers\SmartStatement;
use Nettrine\Migrations\Exceptions\LogicalException;
use Tester\Assert;

require_once __DIR__ . '/../../../bootstrap.php';

// Class name is converted to statement, statement is kept
Toolkit::test(function (): void {
	$statement = new Statement('SomeClass', ['arg1']);

	Assert::equal(new Statement('SomeClass'), SmartStatement::from('SomeClass'));
	Assert::same($statement, SmartStatement::from($statement));
});

// Existing service is referenced, method of service is called
Toolkit::test(function (): void {
	Assert::equal(new Reference('someService'), SmartStatement::from('@someService'));
	Assert::equal(new Reference('App\Service'), SmartStatement::from('@App\Service'));

	$result = SmartStatement::from('@factory::create');

	Assert::type(Statement::class, $result);
	Assert::equal([new Reference('factory'), 'create'], $result->getEntity());
});

// Unsupported type
Toolkit::test(function (): void {
	Assert::exception(static fn () => SmartStatement::from(null), LogicalException::class, 'Unsupported type of service');
});
