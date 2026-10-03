{{--
    Monogram avatar, rendered from a name.

    Replaces an <img> pointing at a public avatar service. Those served
    photographs of unrelated strangers as hospital patients, and cost a
    third-party request on every row of every list.

    Deterministic: the same name always yields the same initials and the same
    colour, so a person is recognisable by their chip across screens.

    Expects (all optional):
      $name     string  the person's name; blank renders a neutral placeholder
      $size     int     diameter in px
      $class    string  extra classes

    aria-hidden because every call site renders the full name beside it -
    announcing the name twice is noise, not accessibility.
--}}
@php
    $name = trim((string) ($name ?? ''));
    $size = (int) ($size ?? 40);

    // First letter of the first name + first letter of the last name, so
    // "Juan Dela Cruz" reads as JC and not as the three initials JDC.
    $parts = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

    if (count($parts) >= 2) {
        $initials = mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1);
    } else {
        $initials = mb_substr($name !== '' ? $name : '?', 0, 2);
    }

    $initials = mb_strtoupper(preg_replace('/[^\p{L}\p{N}]/u', '', $initials) ?: '?');

    // Soft background + matching dark text, all from the theme's own tokens,
    // so a chip never introduces a colour the palette does not have.
    $palette = [
        ['var(--primary-light)', 'var(--primary-dark)'],
        ['var(--info-bg)', 'var(--info)'],
        ['var(--purple-bg)', 'var(--purple)'],
        ['var(--teal-bg)', 'var(--teal)'],
        ['var(--warning-bg-soft)', 'var(--warning-dark)'],
        ['var(--danger-bg)', 'var(--danger-red)'],
        ['var(--success-bg)', 'var(--success)'],
    ];

    // crc32, not crc32b: consistent across platforms, and only has to be
    // consistent, not cryptographic.
    [$bg, $fg] = $name === ''
        ? ['var(--border-lighter)', 'var(--text-secondary)']
        : $palette[crc32($name) % count($palette)];
@endphp

<span class="avatar avatar--ring {{ $class ?? '' }}"
      style="--avatar-size:{{ $size }}px;--avatar-bg:{{ $bg }};--avatar-fg:{{ $fg }};"
      aria-hidden="true">{{ $initials }}</span>