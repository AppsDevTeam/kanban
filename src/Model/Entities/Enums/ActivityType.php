<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities\Enums;

/** Druh záznamu historie tiketu; co k němu patří v `Activity::get()`, je u případu */
enum ActivityType: string
{
	/** data: lane */
	case CREATED = 'created';
	/** data: from, to (názvy sloupců) */
	case MOVED = 'moved';
	case COMPLETED = 'completed';
	case REOPENED = 'reopened';
	/** data: change (added, edited, removed) - text popisu se do historie neukládá */
	case DESCRIPTION_CHANGED = 'description_changed';
	/** data: member (jméno) */
	case MEMBER_ADDED = 'member_added';
	case MEMBER_REMOVED = 'member_removed';
	/** data: start, due (Y-m-d nebo null) */
	case DATES_CHANGED = 'dates_changed';
	/** data: checklist */
	case CHECKLIST_ADDED = 'checklist_added';
	/** data: item */
	case CHECKLIST_ITEM_COMPLETED = 'checklist_item_completed';
	case CHECKLIST_ITEM_REOPENED = 'checklist_item_reopened';
	/** data: item, member (jméno přiřazeného, u odebrání předchozího) */
	case CHECKLIST_ITEM_ASSIGNED = 'checklist_item_assigned';
	case CHECKLIST_ITEM_UNASSIGNED = 'checklist_item_unassigned';
	/** data: attachment (název souboru) */
	case ATTACHMENT_ADDED = 'attachment_added';
	/** data: member (komu), task (ID úkolu projektu) - zapisuje projekt, který úkoly umí (features.tasks) */
	case TASK_CREATED = 'task_created';
}
