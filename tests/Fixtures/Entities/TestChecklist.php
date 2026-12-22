<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Checklist;
use ADT\Kanbadt\Model\Entities\ChecklistTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'checklist')]
class TestChecklist implements Checklist
{
	use ChecklistTrait;
	use IdTrait;
}
