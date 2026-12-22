<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures\Entities;

use ADT\Kanbadt\Model\Entities\Attachment;
use ADT\Kanbadt\Model\Entities\AttachmentTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'attachment')]
class TestAttachment implements Attachment
{
	use AttachmentTrait;
	use IdTrait;
}
