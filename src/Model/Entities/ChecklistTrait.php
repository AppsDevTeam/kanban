<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody kontrolního seznamu (rozhraní Checklist) */
trait ChecklistTrait
{
	#[ORM\ManyToOne(targetEntity: Ticket::class, inversedBy: 'checklists')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Ticket $ticket;

	#[ORM\Column(length: 255)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected string $title;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	protected int $position = 0;

	/** @var Collection<int, ChecklistItem> */
	#[ORM\OneToMany(targetEntity: ChecklistItem::class, mappedBy: 'checklist')]
	#[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
	protected Collection $items;

	public function __construct()
	{
		$this->initChecklist();
	}

	protected function initChecklist(): void
	{
		$this->items = new ArrayCollection();
	}

	public function getTicket(): Ticket
	{
		return $this->ticket;
	}

	public function setTicket(Ticket $ticket): static
	{
		$this->ticket = $ticket;
		return $this;
	}

	public function getTitle(): string
	{
		return $this->title;
	}

	public function setTitle(string $title): static
	{
		$this->title = $title;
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

	/** @return Collection<int, ChecklistItem> */
	public function getItems(): Collection
	{
		return $this->items;
	}

	public function countDone(): int
	{
		return count($this->items->filter(fn (ChecklistItem $item): bool => $item->isDone()));
	}

	public function getProgress(): int
	{
		$count = count($this->items);

		return $count > 0 ? (int) round($this->countDone() / $count * 100) : 0;
	}
}
