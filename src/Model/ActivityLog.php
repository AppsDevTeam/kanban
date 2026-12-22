<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\Model\Entities\Activity;
use ADT\Kanbadt\Model\Entities\Enums\ActivityType;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;
use Doctrine\ORM\EntityManagerInterface;

/** Zápis historie tiketu (Komentáře a aktivita v detailu); uloží se s flushem volajícího */
final class ActivityLog
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly EntityClasses $classes,
	) {
	}

	/** @param array<string, string|int|null> $data */
	public function log(Ticket $ticket, ?Member $actor, ActivityType $type, array $data = []): void
	{
		$class = $this->classes->get(Activity::class);
		$this->em->persist($class::create($ticket, $actor, $type, $data));
	}
}
