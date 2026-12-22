<?php

declare(strict_types=1);

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use ADT\Kanbadt\Tests\Fixtures\Entities;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('Volné texty entit jsou v anonymizovaných pohledech maskované', function (): void {
	$expected = [
		[Entities\TestBoard::class, 'name', AnonymizationType::FREE_TEXT],
		[Entities\TestLane::class, 'name', AnonymizationType::FREE_TEXT],
		[Entities\TestLabel::class, 'name', AnonymizationType::FREE_TEXT],
		[Entities\TestTicket::class, 'title', AnonymizationType::FREE_TEXT],
		[Entities\TestTicket::class, 'description', AnonymizationType::NOTE],
		[Entities\TestChecklist::class, 'title', AnonymizationType::FREE_TEXT],
		[Entities\TestChecklistItem::class, 'text', AnonymizationType::FREE_TEXT],
		[Entities\TestComment::class, 'text', AnonymizationType::NOTE],
		[Entities\TestAttachment::class, 'name', AnonymizationType::FREE_TEXT],
		[Entities\TestActivity::class, 'data', AnonymizationType::NOTE],
	];
	foreach ($expected as [$class, $property, $type]) {
		$attributes = (new ReflectionProperty($class, $property))->getAttributes(Anonymize::class);
		Assert::count(1, $attributes, "$class::\$$property");
		Assert::same($type, $attributes[0]->newInstance()->type, "$class::\$$property");
	}
});
