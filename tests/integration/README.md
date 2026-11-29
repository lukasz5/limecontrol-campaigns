# Native planner and evaluation report integration test

Use Python 3.12+, PHP 8.3 with LimeSurvey's extensions, MariaDB server and client tools, Node.js and Playwright with Chromium. Supply an original LimeSurvey CE archive for one of the two pinned versions. From the repository root, run `python3 scripts/package.py` to build the plugin ZIP. The resulting checksum is written to `dist/SHA256SUMS`. The SQLite store tests run with `php tests/store.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php`; calendar boundary and budget precision tests run with `php tests/calendar-budget.php`.

```sh
python3 tests/integration/run.py /path/to/limesurvey6.17.19.tar.gz --php /path/to/php --upgrade-from dist/LimeControlCampaigns-0.3.0.zip
python3 tests/integration/run.py /path/to/limesurvey7.11.0.zip --elections /path/to/LimeControlElectionPolls-0.13.0.zip
```

Set `PLAYWRIGHT` to the installed Playwright module path and `CHROMIUM` to a Chrome or Chromium executable when needed. If Poppler is on PATH (or `PDFTOTEXT` points to its executable), the test checks the campaign name and all three percentages in the generated PDF. Each run uses a fresh database on a private Unix socket, a loopback-only web server and generated staff credentials. It exercises the native ZIP upload, the global menu with zero surveys, independent coordinator accounts, agenda, budget and all three evaluation stages. With `--upgrade-from`, it also checks that upgrading a working 0.3.0 installation preserves activities, survey indicators, costs and weekly register data.

The reporting test imports and activates three surveys from the practice kit. Synthetic replies cover complete eligible interviews, a skipped answer, “don't know”, ineligibility, refusal, and incomplete interviews. Browser assertions check each stage's numerator and denominator, the CSV preview and confirmed import, replay, correction, invalid rows, the reporting period for costs, access revocation and the printable report.

The editions test creates a new year from the completed campaign, shifts the schedule, checks the empty result fields and retries the same submission. It links an independent active survey, imports a separate register and checks the differences between editions and the effect of revoking survey response access.

The series test adds a third annual edition and checks positive and negative changes in the native UI, stage budgets, the downloaded PDF and CSV, selecting non-consecutive years and revoking survey access before downloading again.
