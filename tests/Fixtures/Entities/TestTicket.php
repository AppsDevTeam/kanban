<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Model\Entities\TicketTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ticket')]
class TestTicket implements Ticket
{
	use TicketTrait;
	use IdTrait;
}
