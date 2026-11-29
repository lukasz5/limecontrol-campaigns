# Native planner integration test

Use Python 3.12+, PHP 8.3 with LimeSurvey's extensions, MariaDB server and client tools, Node.js and Playwright with Chromium. Supply an original LimeSurvey CE archive for one of the two pinned versions. From the repository root, run `python3 scripts/package.py` to build the plugin ZIP. The resulting checksum is written to `dist/SHA256SUMS`. The SQLite store tests run with `php tests/store.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php`; calendar boundary and budget precision tests run with `php tests/calendar-budget.php`.

```sh
python3 tests/integration/run.py /path/to/limesurvey6.17.19.tar.gz --php /path/to/php
python3 tests/integration/run.py /path/to/limesurvey7.11.0.zip --elections /path/to/LimeControlElectionPolls-0.13.0.zip
```

Set `PLAYWRIGHT` to the installed Playwright module path and `CHROMIUM` to a Chrome or Chromium executable when needed. Each run uses a fresh database on a private Unix socket, a loopback-only web server and generated staff credentials. It exercises the native ZIP upload, global menu with zero surveys, coordinator permissions, project isolation, agenda and budget, three evaluation stages and survey linkage through deletion. Passing the optional Elections ZIP also checks coexistence.
