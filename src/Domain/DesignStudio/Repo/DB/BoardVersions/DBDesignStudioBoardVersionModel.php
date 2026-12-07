<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Repo\DB\BoardVersions;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'DesignStudioBoardVersions')]
class DBDesignStudioBoardVersionModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'DesignStudioBoardVersion';

	public const string TABLE_NAME = 'DesignStudioBoardVersions';

	public const string ENTITY_CLASS = 'DDD\Domain\DesignStudio\Entities\BoardVersions\DesignStudioBoardVersion';

	#[ORM\Column(type: 'string')]
	public string $projectKey;

	#[ORM\Column(type: 'string')]
	public string $canvasKey;

	#[ORM\Column(type: 'string')]
	public string $boardKey;

	#[ORM\Column(type: 'string')]
	public string $contentHash;

	#[ORM\Column(type: 'datetime')]
	public DateTime $firstSeenAt;

	#[ORM\Column(type: 'boolean')]
	public bool $isBaseline = false;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

}