# LimeControl Campaigns

A standalone community campaign planner for LimeSurvey CE. A municipality or NGO can start with a calendar, tasks and a budget and add evaluation surveys later. The interface supports Polish, English and German.

For a first exercise, try two example surveys, a weekly CSV, a guide and a sample report. [Download the e-waste practice kit](https://limecontrol.eu/en/campaigns/e-waste/e-waste-practice-kit.zip)

## Set up the planner

Upload the `LimeControlCampaigns-0.4.0.zip` package in the LimeSurvey plugin manager, install it and activate **LimeControlCampaigns**. Grant staff the **Create** global permission for **LimeControl Campaigns**. The global admin menu opens the planner independently of any survey. Each coordinator uses an individual account and sees their own campaigns. The assignee on an activity is a contact label.

Create a campaign, give it a name and choose its currency. Add dated events, local times and locations, then assign tasks and deadlines. Use the monthly calendar and agenda to review delivery or edit costs and status. The budget includes all entries, including cancelled activities. Enter zero for a confirmed zero cost or leave actual cost blank while the cost is unknown. The planner displays the final difference when all actual costs have been entered.

## Connect an evaluation later

Each campaign has an ex ante, mid-term and ex post card. Record the question, indicator and unit, baseline, target, source, criteria, findings and decision. Link one existing survey per stage when it is ready. This includes draft surveys. Opening a survey or changing a link requires the corresponding native permissions. The report calculates indicators from active surveys. The coordinator records interpretation and decisions. Detaching a survey or deleting it in LimeSurvey while the plugin is active preserves the plan and its evaluation records.

Use the ex ante stage to document the need, options and assumptions. At mid-term, compare implementation and spending with the plan and record an adjustment. At ex post, assess outcomes against the baseline and target, consider alternative explanations and record the next decision. Select evaluation criteria proportionately and follow the specific programme and grant conditions. [European Commission Better Regulation Toolbox](https://commission.europa.eu/law/law-making-process/better-regulation/better-regulation-guidelines-and-toolbox/better-regulation-toolbox_en)

## Compare survey results, service use and costs

Open the campaign report from the planner. Each stage can use its own active survey. To read aggregates, the coordinator needs both survey-content and response read permissions for that survey. Define one rule for all three stages. The optional eligibility question restricts the denominator to eligible completed responses. One or two matching answers determine the numerator. In the e-waste example enter `PLACE=A2` and `HOURS=H3`, with the filter `ELIG=Y` and the unknown code `DK`. A blank answer counts in the denominator. Supported questions are unencrypted radio or dropdown lists, yes/no and five-point choices.

Upload the weekly CSV supplied with any of the three practice kits or download the neutral template from the report. Use a stable site code and the Monday of the week. Enter `ex_ante`, `mid_term` or `ex_post`. Enter actual open days and service uses, keeping unknown values blank. Preview new, corrected and unchanged site-weeks, then confirm within 15 minutes. The service-use rate is total uses divided by total open days across complete pairs.

The date on each stage card closes its activity period. The report assigns each event once on its start date and each task on its due date. It shows outstanding costs, entries outside dated periods, changes from baseline and decisions. Print the report or export the stage aggregates as CSV to preserve the figures used in a decision. Updating from 0.3.0 preserves the planner, survey links and existing reports.

## Run the next edition of a campaign

Open the editions view from a campaign and enter a new name. For example, a municipality can plan its 2027 e-waste collection from the 2026 campaign. Entering a start date moves the earliest date on an activity or stage card to that day and shifts the remaining dates by the same number of days. Leaving it empty keeps the original dates. Review opening times, weekdays and holidays after shifting a schedule.

The new edition inherits the organisation, objective, currency, events, tasks, assignees and planned costs. Its evaluation cards retain the questions, indicators, criteria and targets. The shared survey rule starts its own revision history. All activities start as planned. Enter the new actual costs, activity notes, baselines, sources, findings and decisions as the campaign proceeds. Link its surveys and import its own weekly service register. You can reopen the previous edition with its results.

The comparison aligns the same evaluation stages in the two editions. For example, 55% and 60% at ex post differ by 5 percentage points, and 2.60 and 3.00 drop-offs per day open differ by 0.40. Differences in survey results require matching rules, separate sources and permission to read the responses. Differences in service use require complete imported records and a positive denominator on both sides. Check that the groups, sites and periods are comparable before interpreting the change.

## Compare several years and download the results

Open **Year-on-year edition comparison** in the planner. All editions linked by repeating this campaign appear, including branches and editions created in 0.3.0. Select the editions you want and click **Show comparison**. The earliest event, task or evaluation-card date determines the edition year. Undated editions appear last.

The report shows whole-campaign planned and actual spending. For ex ante, mid-term and ex post it also shows the survey indicator, service uses per open day and costs assigned to that stage. An annual change requires one selected edition in each of two consecutive years. An explanation accompanies missing comparisons, including gaps, duplicate years, different survey rules, incomplete service records and unsettled costs. When interpreting results, check whether participants, sites or the observation period changed between years.

In a fictional example, 55%, 60% and 58% of respondents knew the collection site's address and hours after the 2026, 2027 and 2028 campaigns. The annual changes were +5 and −2 percentage points. Service uses per open day were 2.60, 3.00 and 2.80, changing by +0.40 and −0.20. Selecting just 2026 and 2028 retains both observations and marks the missing year for the annual comparison.

**Download PDF** saves a formatted report. **Download CSV** includes the same selected editions, with a row per stage, edition and measure. Separate columns hold the value, unit, prior year, change and availability. In English the CSV uses commas as delimiters and a decimal point. An unavailable number is blank with an accompanying status. A confirmed zero cost is exported as a number.
