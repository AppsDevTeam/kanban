<?php

declare(strict_types=1);

namespace ADT\Kanbadt;

/** Nastavení knihovny z `kanbadt:` (KanbadtExtension) */
final readonly class KanbadtConfig
{
	/**
	 * @param list<string> $defaultLanes sloupce nového boardu
	 * @param bool $tasks u označení kolegy jde zaškrtnout Založit úkol (úkoly zakládá projekt v událostech)
	 * @param int $maxAttachmentSize v bajtech
	 * @param array<string, string> $classes třídy drobných prvků knihovny nahrazené třídami projektu
	 *        (kb-btn-ghost => btn-ghost …) - projekt s vlastními komponentami vypadá jako zbytek aplikace
	 */
	public function __construct(
		public array $defaultLanes = ['K řešení', 'Rozpracováno', 'Hotovo'],
		public bool $tasks = false,
		public int $maxAttachmentSize = 25 * 1024 * 1024,
		public array $classes = [],
	) {
	}

	/** Třída prvku: náhrada projektu, jinak vlastní třída knihovny */
	public function getClass(string $name): string
	{
		return $this->classes[$name] ?? $name;
	}
}
