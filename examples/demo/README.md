# Demo KanbADT

Malá Nette aplikace nad testovacími entitami (`tests/Fixtures/Entities`) a SQLite v `temp/demo.sqlite`.
Přihlášená je vždy Jana, data se při prvním spuštění naplní sama. Reset = smazat `temp/`.

```bash
composer install && npm install          # v kořeni repozitáře
docker run -d --rm --name kanbadt-demo -p 127.0.0.1:8765:8765 -u $(id -u):$(id -g) \
	-v $PWD:/app -w /app --entrypoint php appsdevteam/php:8.5.14-15-20261217-composer \
	-d opcache.enable=0 \
	-S 0.0.0.0:8765 examples/demo/router.php
```

Pak http://127.0.0.1:8765/ (board) a http://127.0.0.1:8765/seznam (přehled boardů). S PHP 8.4+ na počítači
stačí `php -S 127.0.0.1:8765 examples/demo/router.php`. Front-end jde bez bundleru přes import map
z `node_modules`, styly jsou hotové `dist/kanbadt.css` knihovny (po změně SCSS `npm run build`).
Obraz má `opcache.validate_timestamps=0`, bez `-d opcache.enable=0` by server neviděl změny kódu.
