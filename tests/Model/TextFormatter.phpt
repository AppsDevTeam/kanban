<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\TextFormatter;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestMember;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$formatter = new TextFormatter();

Assert::same("&lt;b&gt;a&lt;/b&gt;<br>\n&quot;b&quot;", (string) $formatter->format("<b>a</b>\n\"b\""));
Assert::same(
	'Viz <a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">https://example.com/a?b=1&amp;c=2</a>.',
	(string) $formatter->format('Viz https://example.com/a?b=1&c=2.'),
);
Assert::same(
	'Ahoj <span class="kb-mention">@Jana &lt;N&gt;</span>, @Petr',
	(string) $formatter->format('Ahoj @Jana <N>, @Petr', [new TestMember('Jana <N>')]),
);
