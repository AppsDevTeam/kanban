<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody sloupce boardu (rozhraní Lane) */
trait LaneTrait
{
	#[ORM\ManyToOne(targetEntity: Board::class, inversedBy: 'lanes')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Board $board;

	#[ORM\Column(length: 100, nullable: false)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected string $name;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	protected int $position = 0;

	/** @var Collection<int, Ticket> */
	#[ORM\OneToMany(targetEntity: Ticket::class, mappedBy: 'lane')]
	#[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
	protected Collection $tickets;

	public function __construct()
	{
		$this->initLane();
	}

	protected function initLane(): void
	{
		$this->tickets = new ArrayCollection();
	}

	public function getBoard(): Board
	{
		return $this->board;
	}

	public function setBoard(Board $board): static
	{
		$this->board = $board;
		return $this;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function setName(string $name): static
	{
		$this->name = $name;
		return $this;
	}

	public function getPosition(): int
	{
		return $this->position;
	}

	public function setPosition(int $position): static
	{
		$this->position = $position;
		return $this;
	}

	/** @return Collection<int, Ticket> */
	public function getTickets(): Collection
	{
		return $this->tickets;
	}
}
