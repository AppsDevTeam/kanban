<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Comment;
use ADT\Kanbadt\Model\Entities\CommentTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'comment')]
class TestComment implements Comment
{
	use CommentTrait;
	use IdTrait;
}
