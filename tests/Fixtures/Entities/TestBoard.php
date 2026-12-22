<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\BoardTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'board')]
class TestBoard implements Board
{
	use BoardTrait;
	use IdTrait;
}
