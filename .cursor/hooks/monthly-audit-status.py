#!/usr/bin/env python3
"""Tell a new Cursor session whether the monthly audit is running, and why."""

import json
import sys
from datetime import date, timedelta
from pathlib import Path

sys.stdin.read()

WINDOW_DAYS = 30
PROGRESS = Path("progress.ai")


def completed_audit_dates(text: str) -> list[date]:
    dates: list[date] = []
    sections = text.split("\n### ")
    for section in sections[1:]:
        header, _, body = section.partition("\n")
        try:
            stamp = date.fromisoformat(header[:10])
        except ValueError:
            continue
        lowered = body.lower()
        if "no scan was run" in lowered:
            continue
        if "composer audit" not in lowered or "npm audit" not in lowered:
            continue
        if not any(token in lowered for token in ("exit", "vulnerabilit", "advisories", "found")):
            continue
        dates.append(stamp)
    return dates


def status_text() -> str:
    if not PROGRESS.is_file():
        return (
            "The monthly vulnerability audit is running because progress.ai "
            "does not exist, so no completed scan is on record. Run "
            "`composer audit --locked` and `npm audit --audit-level=high` once "
            "before other work, then write the completed entry in progress.ai."
        )

    dates = completed_audit_dates(PROGRESS.read_text())
    if not dates:
        return (
            "The monthly vulnerability audit is running because progress.ai "
            "has no completed scan. Run `composer audit --locked` and "
            "`npm audit --audit-level=high` once before other work, then write "
            "the completed entry in progress.ai."
        )

    latest = max(dates)
    due_on = latest + timedelta(days=WINDOW_DAYS)
    if date.today() < due_on:
        return (
            f"The monthly vulnerability audit is not running. The last "
            f"completed scan was {latest.isoformat()}, which is inside the "
            f"30-day window. The next window opens {due_on.isoformat()}. "
            "Do not run composer audit or npm audit."
        )

    return (
        f"The monthly vulnerability audit is running because the last "
        f"completed scan was {latest.isoformat()}, and the 30-day window "
        f"opened {due_on.isoformat()}. Run `composer audit --locked` and "
        "`npm audit --audit-level=high` once before other work, then write "
        "the completed entry in progress.ai."
    )


message = (
    "Monthly audit status for the first sentence of your reply: "
    + status_text()
)
json.dump({"additional_context": message}, sys.stdout)
print()
