<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;

interface BoardListControlFactory
{
	/**
	 * @param list<Board> $boards boardy, které přihlášený vidí
	 * @param callable(Board, ?Ticket): string $boardLink odkaz na board (s otevřeným tiketem)
	 */
	public function create(array $boards, Member $currentMember, callable $boardLink): BoardListControl;
}
