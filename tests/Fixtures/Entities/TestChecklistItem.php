<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\ChecklistItem;
use ADT\Kanbadt\Model\Entities\ChecklistItemTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'checklist_item')]
class TestChecklistItem implements ChecklistItem
{
	use ChecklistItemTrait;
	use IdTrait;
}
