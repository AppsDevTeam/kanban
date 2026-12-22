<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

/**
 * Uživatel aplikace, který může být členem boardu. Projekt mapuje
 * rozhraní na svou entitu přes `kanbadt: entities: member:` (ResolveTargetEntityListener).
 * Metody mají prefix, aby se nepraly s metodami entity projektu.
 */
interface Member
{
	public function getId(): ?int;

	/** Celé jméno - na avataru, v označení (@Jméno) a v historii tiketu */
	public function getMemberName(): string;

	/** Adresa obrázku avataru; null = avatar z iniciál */
	public function getMemberAvatarUrl(): ?string;
}
