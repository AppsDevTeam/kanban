<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Attachments;

/** Příloha se nepřiložila - zpráva je hláška pro uživatele (co se stalo a co dělat dál) */
class AttachmentRejectedException extends \RuntimeException
{
}
