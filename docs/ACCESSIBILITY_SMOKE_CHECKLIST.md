# Accessibility Smoke Test Checklist

Use this checklist after installing with the optional demo records enabled in the installer. The demo seed creates employees, attendance, leave, expenses, performance, and payroll starter data so pages have realistic content to test.

## Setup

- Install the app through `/install/`.
- Check `Install demo records for UI, reporting, and accessibility smoke testing` during Database Setup.
- Create the first Company Admin account.
- Sign in as the Company Admin.

## Keyboard Navigation

- Tab from the browser address bar into the app.
- Confirm focus is always visible.
- Confirm the sidebar/mobile navigation can be reached by keyboard.
- Confirm modals, offcanvas navigation, and tab panels can be opened and closed by keyboard.
- Confirm all form fields and buttons have understandable labels.

## Screen Reader Semantics

- Confirm each page has one clear main heading.
- Confirm tables announce column headers.
- Confirm icon-only actions have labels or tooltips.
- Confirm empty states describe what the user can do next.
- Confirm status badges do not rely on color alone.

## Mobile

- Test at 390px width.
- Confirm navigation uses the offcanvas menu.
- Confirm tables become labeled record cards.
- Confirm form controls do not overflow.
- Confirm employee profile tabs can scroll horizontally without hiding content.

## Color And Contrast

- Test each theme accent in Settings.
- Confirm primary buttons, focus rings, badges, and sidebar links remain readable.
- Confirm compact density does not reduce tap targets below practical use.

## Critical Workflows

- Clock in and clock out from Dashboard and Attendance.
- Upload a document.
- Submit leave.
- Submit an expense.
- Open an employee profile and move across all tabs.
- Run through reports and payroll pages with demo data visible.

## Pass Criteria

- No keyboard trap.
- No unlabeled critical control.
- No clipped text in sidebar, tabs, buttons, forms, or mobile table cards.
- No workflow requires hover-only interaction.
- Empty states appear for modules with no records.
