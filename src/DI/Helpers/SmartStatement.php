<?php declare(strict_types = 1);

namespace Nettrine\Migrations\DI\Helpers;

use Nette\DI\Definitions\Reference;
use Nette\DI\Definitions\Statement;
use Nettrine\Migrations\Exceptions\LogicalException;

final class SmartStatement
{

	public static function from(mixed $service): Statement|Reference
	{
		if (is_string($service) && str_starts_with($service, '@') && !str_contains($service, '::')) {
			// Statement would create another instance of the referenced service
			return new Reference(substr($service, 1));
		} elseif (is_string($service)) {
			return new Statement($service);
		} elseif ($service instanceof Statement) {
			return $service;
		} else {
			throw new LogicalException('Unsupported type of service');
		}
	}

}
