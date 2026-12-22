<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Lane;
use ADT\Kanbadt\Model\Entities\LaneTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'lane')]
class TestLane implements Lane
{
	use LaneTrait;
	use IdTrait;
}
