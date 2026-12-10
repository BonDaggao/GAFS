# SMS Setup

GAFS A-Watch can send a parent/guardian SMS when a student's first morning gate scan is recorded. This runs alongside the existing arrival email and requires a parent/guardian number on the student's record.

## Configure Semaphore

SMS sending is disabled by default. Keep it disabled until the school authorizes SMS notifications. To enable it later, set `SEMAPHORE_ENABLED=true` along with the Semaphore credentials in `backend/.env`.

Semaphore provides an SMS API for Philippine mobile numbers. Create an account and API key at [semaphore.co](https://semaphore.co/), then add the following to `backend/.env`:

```env
SEMAPHORE_ENABLED=true
SEMAPHORE_API_KEY=your-api-key
```

Optionally configure an active sender name from your Semaphore account:

```env
SEMAPHORE_SENDER_NAME=YourSenderName
```

Each arrival SMS starts with `GAFSAWATCH: [student name] arrived at school.`, followed by the student's number, arrival date and time, frontend link, and school sign-off. Longer messages may be billed as multiple SMS segments.

The queue worker must be running to process SMS notifications:

```bash
cd backend
php artisan queue:work
```

When `SEMAPHORE_ENABLED` is false, gate scans do not queue SMS jobs, and any already-queued arrival SMS job exits without sending. If the parent/guardian number is empty, no SMS is queued. Philippine mobile numbers entered in local format, such as `0956 359 5640`, are converted to international format (`639563595640`) before sending. Numbers already entered with the `+63` country code are also accepted. Messages are billable by Semaphore; configure an API key and account credits before enabling this in production.
