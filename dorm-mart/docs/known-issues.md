# Known issues

This replaces the team's Bug Fixes document, which was deleted from Google Drive ([#274](https://github.com/SameerJain/Dorm-Mart/issues/274)). It was written in December 2026 from the cards linked below.

The [Scrum board](https://github.com/users/SameerJain/projects/3) is the live list. File new bugs there as their own card instead of adding them here ([#235](https://github.com/SameerJain/Dorm-Mart/issues/235)). For what has already been fixed, see [#166](https://github.com/SameerJain/Dorm-Mart/issues/166) (Sprint 5) and the checklist near the end of [#171](https://github.com/SameerJain/Dorm-Mart/issues/171).

## Still open

| Area | What's left | Card |
| --- | --- | --- |
| Forms | Redesigns of Create New Listing and Confirm Purchase are planned but not decided | [#171](https://github.com/SameerJain/Dorm-Mart/issues/171) |
| Very large screens | Layouts for ultrawide and other very large screens are still on the list | [#171](https://github.com/SameerJain/Dorm-Mart/issues/171) |
| Sample data | Seed listings and reviews need more natural text and more photos and videos | [#171](https://github.com/SameerJain/Dorm-Mart/issues/171) |
| Accessibility | The app hasn't been tested from start to finish with a real screen reader | [#229](https://github.com/SameerJain/Dorm-Mart/issues/229) |
| Email | Account emails can land in spam, so the app tells people to look there | [#190](https://github.com/SameerJain/Dorm-Mart/issues/190) |
| Payments | Built-in payment is a demo. No real money moves until the [Stripe checklist](stripe-activation-checklist.md) is done. | [#230](https://github.com/SameerJain/Dorm-Mart/issues/230) |
| Browser notifications | They need keys and a worker service on the server. See [BROWSER_PUSH.md](BROWSER_PUSH.md). | [#281](https://github.com/SameerJain/Dorm-Mart/issues/281) |
| Legal text | The Terms of Service and Privacy Policy need a final read and approval | [#152](https://github.com/SameerJain/Dorm-Mart/issues/152) |
| Formatting | The codebase hasn't been run through its formatters in one pass. See [formatters.md](formatters.md). | [#154](https://github.com/SameerJain/Dorm-Mart/issues/154) |

## Limits that are on purpose

- Reviews and buyer ratings can't be edited or deleted after they're sent. See [ratings-and-profile.md](ratings-and-profile.md).
- A seller can resend a declined purchase confirmation once. After a second decline, they cancel the scheduled purchase and make a new one.
- Each account can have up to 25 active listings and 25 drafts.
- People are logged out after 30 minutes without activity.
