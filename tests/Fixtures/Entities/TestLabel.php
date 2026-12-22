<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Label;
use ADT\Kanbadt\Model\Entities\LabelTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'label')]
class TestLabel implements Label
{
	use LabelTrait;
	use IdTrait;
}
