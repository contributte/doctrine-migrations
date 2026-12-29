<?php declare(strict_types = 1);

namespace Tests\Fixtures\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101120000 extends AbstractMigration
{

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE invoice (id INTEGER NOT NULL PRIMARY KEY, number VARCHAR(20) NOT NULL)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE invoice');
	}

}
