<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Repo\DB\ViewerStates;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\PersistentCollection;
use DateTime;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;

#[ORM\Entity]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
#[ORM\Table(name: 'DesignStudioViewerStates')]
class DBDesignStudioViewerStateModel extends DoctrineModel
{
	public const string MODEL_ALIAS = 'DesignStudioViewerState';

	public const string TABLE_NAME = 'DesignStudioViewerStates';

	public const string ENTITY_CLASS = 'DDD\Domain\DesignStudio\Entities\ViewerStates\DesignStudioViewerState';

	#[ORM\Column(type: 'integer')]
	public int $accountId;

	#[ORM\Column(type: 'json')]
	public mixed $preferences;

	#[ORM\Column(type: 'json')]
	public mixed $recentVisits;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'integer')]
	public int $id;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $created;

	#[ORM\Column(type: 'datetime')]
	public ?DateTime $updated;

}