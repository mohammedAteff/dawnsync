@extends('layout')
@section('title', 'Help')
@section('content')<h1>Help & privacy</h1>
    <section>
        <h2>Schedule your first warm-up</h2>
        <p>Add an account and select <strong>Connect ChatGPT</strong>. Finish sign-in on OpenAI, select <strong>Automate warm-ups</strong>, choose your times, preview the dates and select
            <strong>Approve and save</strong>. An active server cron can post the warm-up while your device is
            off.</p>
    </section>
    <section>
        <h2>Read the result</h2>
        <p>Activity shows the morning brief for a completed subscription warm-up or the result of a notification-only plan. Telegram delivery has a separate status. Connected accounts refresh usage every 15 minutes. You can record usage manually for other accounts. An overdue heartbeat needs the
            hosting operator’s attention.</p>
    </section>
    <section>
        <h2>Your data</h2>
        <p>This independent application stores your profile, manual account labels, schedules and optional usage
            entries. Connecting Codex stores its sign-in profile privately on this host and saves completed morning briefs in Activity. Linking Telegram stores your numeric chat and sender IDs. A delivery already sent can remain
            in Telegram. Unlink in Settings to remove the binding and its delivery records.</p>
        <p>Profile deletion removes personal records and queued deliveries. Rotating backups can retain older
            copies until the operator’s backup retention period ends. Email is optional. Save your recovery codes
            privately.</p>
</section>@endsection
