<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Demo;

use ADT\Kanbadt\Model\BoardService;
use ADT\Kanbadt\Model\TicketService;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestBoard;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestMember;
use Doctrine\ORM\EntityManagerInterface;

/** Ukázková data: board Web se třemi členy a pár tiketů, druhý board Marketing */
final class DemoSeeder
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly BoardService $boards,
		private readonly TicketService $tickets,
	) {
	}

	public function seedIfEmpty(): void
	{
		if ($this->em->getRepository(TestMember::class)->count([]) > 0) {
			return;
		}
		$jana = new TestMember('Jana Nováková');
		$petr = new TestMember('Petr Svoboda');
		$karel = new TestMember('Karel Dvořák');
		foreach ([$jana, $petr, $karel] as $member) {
			$this->em->persist($member);
		}

		$web = (new TestBoard())->setName('Web');
		foreach ([$jana, $petr, $karel] as $member) {
			$web->addMember($member);
		}
		$this->boards->setUpNewBoard($web);
		[$todo, $doing, $done] = $web->getLanes()->toArray();
		$labels = $web->getLabels()->toArray();
		$today = new \DateTimeImmutable('today');

		$header = $this->boards->addTicket($todo, 'Nová hlavička webu', $jana);
		$this->em->flush();
		$this->tickets->setDescription($header, "Podle návrhu z https://example.com/navrh\nLogo vlevo, menu vpravo.", $jana);
		$this->tickets->setDates($header, $today->modify('-2 days'), $today->modify('+5 days'), $jana);
		$this->tickets->toggleLabel($header, $labels[0]);
		$this->tickets->toggleMember($header, $jana, $jana);
		$this->tickets->toggleMember($header, $petr, $jana);
		$checklist = $this->tickets->addChecklist($header, 'Úkoly', $jana);
		$this->tickets->addChecklistItem($checklist, 'Připravit logo', $jana, $petr);
		$this->tickets->addChecklistItem($checklist, 'Menu na mobilu', $jana);
		$this->tickets->toggleChecklistItem($checklist->getItems()->first(), $petr);
		$this->tickets->addComment($header, $petr, 'Logo pošlu zítra, @Jana Nováková', [(int) $jana->getId()]);

		$footer = $this->boards->addTicket($todo, 'Patička s kontakty', $petr);
		$this->em->flush();
		$this->tickets->setDates($footer, null, $today->modify('-1 day'), $petr);
		$this->tickets->toggleLabel($footer, $labels[3]);
		$this->tickets->toggleMember($footer, $karel, $petr);

		$search = $this->boards->addTicket($doing, 'Vyhledávání', $karel);
		$this->em->flush();
		$this->tickets->setDates($search, $today, $today->modify('+14 days'), $karel);
		$this->tickets->toggleLabel($search, $labels[5]);
		$this->tickets->toggleMember($search, $jana, $karel);

		$launch = $this->boards->addTicket($done, 'Doména a hosting', $jana);
		$this->em->flush();
		$this->tickets->setDates($launch, $today->modify('-20 days'), $today->modify('-10 days'), $jana);
		$this->tickets->toggleCompleted($launch, $jana);

		$marketing = (new TestBoard())->setName('Marketing');
		$marketing->addMember($jana)->addMember($karel);
		$this->boards->setUpNewBoard($marketing);
		$newsletter = $this->boards->addTicket($marketing->getLanes()->first(), 'Newsletter na leden', $karel);
		$this->em->flush();
		$this->tickets->setDates($newsletter, $today->modify('+7 days'), $today->modify('+10 days'), $karel);
	}
}
