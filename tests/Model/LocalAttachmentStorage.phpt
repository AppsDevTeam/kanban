<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\Attachments\AttachmentRejectedException;
use ADT\Kanbadt\Model\Attachments\LocalAttachmentStorage;
use Nette\Http\FileUpload;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$storage = new LocalAttachmentStorage(TEMP_DIR . '/storage');
$tmp = TEMP_DIR . '/upload';
file_put_contents($tmp, 'obsah');
$upload = new FileUpload(['name' => '../../evil.php', 'size' => 5, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK]);

$key = $storage->store($upload);
Assert::match('~^\d{4}/\d{2}/[a-z0-9]{32}$~', $key);
Assert::same('obsah', file_get_contents($storage->getPath($key)));
Assert::null($storage->getPath('../' . $key));
Assert::null($storage->getPath('2026/12/' . str_repeat('a', 32)));

$storage->delete($key);
Assert::null($storage->getPath($key));
$storage->delete($key);

Assert::exception(
	fn () => $storage->store(new FileUpload(['name' => 'a', 'size' => 0, 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL])),
	AttachmentRejectedException::class,
);
