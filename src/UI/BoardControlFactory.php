<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Member;

interface BoardControlFactory
{
	/** Kdo board smí vidět, rozhoduje projekt - sem posílá jen board, který přihlášenému patří */
	public function create(Board $board, Member $currentMember): BoardControl;
}
