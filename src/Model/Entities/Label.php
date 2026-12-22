<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\Kanbadt\Model\Entities\Enums\LabelColor;

/** Štítek boardu (jako v Trellu): barva a nepovinný název, tikety boardu si ho přidávají */
interface Label
{
	public function getId(): ?int;

	public function getBoard(): Board;

	public function setBoard(Board $board): static;

	public function getName(): ?string;

	public function setName(?string $name): static;

	public function getColor(): LabelColor;

	public function setColor(LabelColor $color): static;

	/** Popisek pro čtečku obrazovky a tooltip - název, bez něj barva */
	public function getTitle(): string;
}
