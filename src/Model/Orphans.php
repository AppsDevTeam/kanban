<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\Model\Entities\Activity;
use ADT\Kanbadt\Model\Entities\Attachment;
use ADT\Kanbadt\Model\Entities\Checklist;
use ADT\Kanbadt\Model\Entities\ChecklistItem;
use ADT\Kanbadt\Model\Entities\Comment;
use ADT\Kanbadt\Model\Entities\Label;
use ADT\Kanbadt\Model\Entities\Lane;
use ADT\Kanbadt\Model\Entities\Ticket;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Smazání boardu, sloupce, tiketu nebo seznamu dělá DB (ON DELETE CASCADE), načtené entity pod
 * nimi ale zůstanou v UnitOfWork a další flush v témž požadavku by na nich spadl („new entity
 * found through relationship“). Po takovém smazání se odpojí.
 */
final class Orphans
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly EntityClasses $classes,
	) {
	}

	public function detach(): void
	{
		// Pořadí od rodičů - odpojený rodič už em->contains() nevrací
		$parents = [
			Lane::class => fn (Lane $lane): object => $lane->getBoard(),
			Label::class => fn (Label $label): object => $label->getBoard(),
			Ticket::class => fn (Ticket $ticket): object => $ticket->getLane(),
			Checklist::class => fn (Checklist $checklist): object => $checklist->getTicket(),
			ChecklistItem::class => fn (ChecklistItem $item): object => $item->getChecklist(),
			Comment::class => fn (Comment $comment): object => $comment->getTicket(),
			Attachment::class => fn (Attachment $attachment): object => $attachment->getTicket(),
			Activity::class => fn (Activity $activity): object => $activity->getTicket(),
		];
		$identityMap = $this->em->getUnitOfWork()->getIdentityMap();
		foreach ($parents as $interface => $parent) {
			$class = $this->classes->get($interface);
			$rootClass = $this->em->getClassMetadata($class)->rootEntityName;
			foreach ($identityMap[$rootClass] ?? [] as $entity) {
				if ($entity instanceof $interface && !$this->em->contains($parent($entity))) {
					$this->em->detach($entity);
				}
			}
		}
	}
}
