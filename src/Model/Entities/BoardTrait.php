<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sloupce a metody boardu (rozhraní Board). Entita projektu: #[ORM\Entity] + implements Board
 * + use BoardTrait, `id` dává projekt.
 */
trait BoardTrait
{
	#[ORM\Column(length: 255, nullable: false)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected string $name;

	/** @var Collection<int, Member> */
	#[ORM\ManyToMany(targetEntity: Member::class)]
	#[ORM\JoinTable(name: 'kanbadt_board_member')]
	#[ORM\JoinColumn(onDelete: 'CASCADE')]
	#[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
	protected Collection $members;

	/** @var Collection<int, Lane> */
	#[ORM\OneToMany(targetEntity: Lane::class, mappedBy: 'board')]
	#[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
	protected Collection $lanes;

	/** @var Collection<int, Label> */
	#[ORM\OneToMany(targetEntity: Label::class, mappedBy: 'board')]
	#[ORM\OrderBy(['id' => 'ASC'])]
	protected Collection $labels;

	public function __construct()
	{
		$this->initBoard();
	}

	protected function initBoard(): void
	{
		$this->members = new ArrayCollection();
		$this->lanes = new ArrayCollection();
		$this->labels = new ArrayCollection();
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

	/** @return Collection<int, Member> */
	public function getMembers(): Collection
	{
		return $this->members;
	}

	public function addMember(Member $member): static
	{
		if (!$this->members->contains($member)) {
			$this->members->add($member);
		}
		return $this;
	}

	public function removeMember(Member $member): static
	{
		$this->members->removeElement($member);
		return $this;
	}

	public function isMember(Member|int $member): bool
	{
		$id = $member instanceof Member ? $member->getId() : $member;

		return $this->members->exists(fn (int|string $key, Member $item): bool => $item->getId() === $id);
	}

	/** @return Collection<int, Lane> */
	public function getLanes(): Collection
	{
		return $this->lanes;
	}

	public function addLane(Lane $lane): static
	{
		$lane->setBoard($this);
		if (!$this->lanes->contains($lane)) {
			$this->lanes->add($lane);
		}
		return $this;
	}

	/** @return Collection<int, Label> */
	public function getLabels(): Collection
	{
		return $this->labels;
	}

	public function addLabel(Label $label): static
	{
		$label->setBoard($this);
		if (!$this->labels->contains($label)) {
			$this->labels->add($label);
		}
		return $this;
	}
}
