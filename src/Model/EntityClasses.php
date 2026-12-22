<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\Model\Entities\Activity;
use ADT\Kanbadt\Model\Entities\Attachment;
use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Checklist;
use ADT\Kanbadt\Model\Entities\ChecklistItem;
use ADT\Kanbadt\Model\Entities\Comment;
use ADT\Kanbadt\Model\Entities\Label;
use ADT\Kanbadt\Model\Entities\Lane;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;

/** Rozhraní entit knihovny => entity projektu (`kanbadt: entities:`) */
final class EntityClasses
{
	/** Klíč v konfiguraci => rozhraní */
	public const array INTERFACES = [
		'board' => Board::class,
		'lane' => Lane::class,
		'label' => Label::class,
		'ticket' => Ticket::class,
		'checklist' => Checklist::class,
		'checklistItem' => ChecklistItem::class,
		'comment' => Comment::class,
		'attachment' => Attachment::class,
		'activity' => Activity::class,
		'member' => Member::class,
	];

	/** @param array<class-string, class-string> $classes rozhraní => třída projektu */
	public function __construct(
		private readonly array $classes,
	) {
	}

	/**
	 * @template T of object
	 * @param class-string<T> $interface
	 * @return class-string<T>
	 */
	public function get(string $interface): string
	{
		if (!isset($this->classes[$interface])) {
			throw new \LogicException("Entity for $interface is not configured in kanbadt: entities.");
		}

		/** @var class-string<T> */
		return $this->classes[$interface];
	}

	/**
	 * @template T of object
	 * @param class-string<T> $interface
	 * @return T
	 */
	public function create(string $interface): object
	{
		$class = $this->get($interface);

		return new $class();
	}

	/** @return array<class-string, class-string> */
	public function all(): array
	{
		return $this->classes;
	}
}
