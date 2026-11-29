# LimeControl Campaigns · Municipal e-waste collection

This kit shows how a municipality or NGO can check whether more residents know where and when to drop off old electrical equipment, and whether the collection centre receives more drop-offs per day. Example Municipality is a fictional Polish municipality. The address, activities, costs and results are illustrative. All costs are in Polish złoty (PLN).

| File | How to use it |
| --- | --- |
| [One-page report](report.pdf) | See the findings and the decision facing the campaign coordinator. |
| [Blank site log](log-template.csv) · [Worked example](log-example.csv) | Start a log for your own centre or check the calculations against nine weeks of sample records. |
| [Before survey](e-waste-before.lss) · [After survey](e-waste-after.lss) | Import each survey separately into LimeSurvey. The report illustrates how to present the results of two surveys. |

## Measurement dates

The campaign ran from **31 August to 6 September 2026**. The site operator compared four full weeks before the campaign (3–30 August) with five full weeks after it (7 September–11 October), omitting the campaign week. Residents answered the surveys during two shorter windows, **24–30 August** and **7–13 September**.

## Keep the site log

Import the CSV into a spreadsheet as UTF-8 text with a **comma** delimiter. Both CSV files include a UTF-8 byte order mark (BOM). Keep the column headers when adding records. Use one row per collection centre per week, Monday to Sunday.

| Column | What to enter |
| --- | --- |
| `site_id` | A permanent site code, such as `PSZOK01` for the municipal collection centre in this example. |
| `week_start` | The Monday in YYYY-MM-DD format. The site code and Monday identify one record. To make a correction, update that row. |
| `period` | Enter `before` or `after` according to the comparison dates. |
| `days_open` | The actual number of days the centre opened that week, from 0 to 7. |
| `drop_offs` | A whole number of drop-offs, zero or higher. A resident bringing several items in one visit counts as one drop-off. The same household can visit again. |
| `notes` | An optional operational note, such as a change in hours, a scale failure or another local collection. Keep the notes free of personal data. |

**Zero and missing values.** If the centre opened but received no drop-offs, enter the actual days open and zero drop-offs. If it was closed for the full week, enter zero in both fields. Leave unknown values blank and record the reason in the notes. Check for missing weeks within each period, duplicated site-and-week pairs and positive drop-offs against zero days open. Resolve discrepancies before reporting. For a partial estimate, use only rows where both numbers are known and state which weeks or sites have incomplete data. If the total days open is zero, the rate is undefined.

**Drop-offs per day open.** For each period, divide total drop-offs by total days open. This gives each open day equal weight even when weekly schedules differ. The centre normally opened on Tuesdays, Thursdays and Saturdays. In the week starting 10 August it opened on Wednesday 12 August in place of Saturday 15 August. The log gives 24 drop-offs in 12 open days before the campaign (**2.0 per day**) and 39 in 15 open days afterwards (**2.6 per day**). The target was at least **2.5 per day**.

## Run the two surveys

1. In the LimeSurvey administration interface, import the two LSS files as separate surveys. Record the IDs and preview both surveys. For real fieldwork, adapt the municipality name, dates, instructions and all address and opening-hour options in both copies. Confirm the correct answers with the operator. Check anonymous response settings, disabled IP address, referrer and timestamp logging, and the path for ineligible respondents. Activate each survey for its own fieldwork dates.
2. Recruit a separate sample of adult residents for each survey. Use the same locations, days of the week, times, invitation and survey mode in both rounds. Recruit outside the centre as well, so that people who have never used it can take part. Record the recruitment conditions and number of respondents. Keep the correct address and hours out of invitations and respondent instructions. Analyse the two samples independently.
3. For each survey, export **completed responses** with **answer codes**. Include only eligible respondents (`ELIG=Y`). People who report that they are ineligible or prefer not to say may finish a shortened survey. Exclude those records from the calculation. Count a respondent as knowing the service only if both `PLACE=A2` and `HOURS=H3`. The analyst’s key for this example is **Przemysłowa 8**, Tuesdays, Thursdays and Saturdays, **09:00–15:00**.
4. Divide that count by **all eligible completed responses** for the same survey. Keep respondents who selected “I don’t know” (`DK`) or left an answer blank in the denominator. Report separately the percentage with at least one `DK` and the percentage with at least one blank across the two questions. Someone can appear in both groups. The optional `SEEN` question in the after survey asks about noticing campaign information in the past four weeks and is scored separately from knowledge.

## Read the results

| Source | Before or planned | After or delivered |
| --- | --- | --- |
| Site operator’s weekly CSV | 2.0 drop-offs per day open. Target ≥2.5 | 2.6 drop-offs per day open |
| Illustrative surveys, both answers correct | 42 of 100 eligible respondents (42%). Target ≥60% | 55 of 100 (55%), up 13 percentage points |
| Coordinator’s activity plan | 4 staffed information sessions and 2 public notices | All 6 activities delivered |
| Coordinator’s cost record | PLN 2,400 budgeted | PLN 2,280 spent, or 95% of the budget |

The information sessions took place independently of the centre’s opening schedule. Knowledge remained 5 percentage points below target. The example report recommends repeating the message with the address and opening hours, and comparing drop-offs with the same weeks of the previous year before increasing the budget.

The surveys describe knowledge among the people recruited. How far the findings apply to all residents depends on the sampling method. Seasonality, changing opening hours and other collections may also affect drop-offs. To estimate how much of the change the campaign caused, plan a suitable comparison before running it.
