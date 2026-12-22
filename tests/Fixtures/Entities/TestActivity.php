<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Activity;
use ADT\Kanbadt\Model\Entities\ActivityTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'activity')]
class TestActivity implements Activity
{
	use ActivityTrait;
	use IdTrait;
}
