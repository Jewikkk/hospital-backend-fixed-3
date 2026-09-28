{{--
  A fresh key per rendered form. A double-submit, a browser "resend", or a
  flaky connection that retries the POST all reuse the same key, and
  EnsureIdempotency replays the first response instead of recording the
  payment / void / finalize a second time.
--}}
<input type="hidden" name="_idem_key" value="{{ bin2hex(random_bytes(16)) }}">
