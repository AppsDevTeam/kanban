<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Member;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'member')]
class TestMember implements Member
{
	use IdTrait;

	public function __construct(
		#[ORM\Column(length: 100)]
		protected string $name = '',
		#[ORM\Column(length: 255, nullable: true)]
		protected ?string $avatarUrl = null,
	) {
	}

	public function getMemberName(): string
	{
		return $this->name;
	}

	public function getMemberAvatarUrl(): ?string
	{
		return $this->avatarUrl;
	}
}
