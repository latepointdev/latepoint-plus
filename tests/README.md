# Tests

Plain PHP scripts that run the Gift Cards and Dynamic Pricing logic against SQLite with small stand-ins for WordPress and LatePoint (`stubs2.php`). They check the money maths, the ledger, scheduling, reminders, store credit, cashback, the pricing rules, the Email Templates variables, per-date reminder scheduling and event form choice, buyer-chosen gift card amounts, Airwallex payment checks and refunds, gift card packages and refunds, the reschedule limit, and calendar event text. They do **not** run inside WordPress or LatePoint.

    for t in *_test.php; do php "$t" | tail -1; done
