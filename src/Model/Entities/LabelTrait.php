<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use ADT\Kanbadt\Model\Entities\Enums\LabelColor;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody štítku boardu (rozhraní Label) */
trait LabelTrait
{
	#[ORM\ManyToOne(targetEntity: Board::class, inversedBy: 'labels')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Board $board;

	#[ORM\Column(length: 100, nullable: true)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected ?string $name = null;

	#[ORM\Column(type: 'string', length: 20, enumType: LabelColor::class)]
	protected LabelColor $color = LabelColor::GREEN;

	public function getBoard(): Board
	{
		return $this->board;
	}

	public function setBoard(Board $board): static
	{
		$this->board = $board;
		return $this;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	public function setName(?string $name): static
	{
		$this->name = $name;
		return $this;
	}

	public function getColor(): LabelColor
	{
		return $this->color;
	}

	public function setColor(LabelColor $color): static
	{
		$this->color = $color;
		return $this;
	}

	public function getTitle(): string
	{
		return $this->name ?? $this->color->label();
	}
}
