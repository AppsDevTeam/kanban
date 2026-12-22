<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use Doctrine\ORM\Mapping as ORM;

trait IdTrait
{
	#[ORM\Id]
	#[ORM\Column(type: 'integer')]
	#[ORM\GeneratedValue]
	protected ?int $id = null;

	public function getId(): ?int
	{
		return $this->id;
	}
}
