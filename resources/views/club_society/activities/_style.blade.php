@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .sa-page .sa-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .sa-page .sa-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .sa-page .sa-info { background: #e8eefc; border-radius: .5rem; padding: .85rem 1rem; display: flex; gap: .6rem; align-items: flex-start; }
    .sa-page .sa-info i { color: var(--bs-primary); margin-top: .1rem; }
    .sa-page .sa-segment { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .sa-page .sa-segment a { padding: .45rem 1rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); text-decoration: none; }
    .sa-page .sa-segment a.active { background: var(--bs-primary); color: #fff; }
    .sa-page .sa-segment a:focus-visible, .sa-page .sa-tile:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    .sa-page .sa-tile { display: flex; flex-direction: column; height: 100%; border: 1px solid var(--bs-border-color); border-radius: .75rem; overflow: hidden; background: #fff; color: inherit; text-decoration: none; }
    .sa-page .sa-tile:hover { box-shadow: 0 .25rem .75rem rgba(0,0,0,.08); }
    .sa-page .sa-cover { position: relative; display: flex; align-items: center; justify-content: center; color: #fff; overflow: hidden; background-size: cover; background-position: center; }
    .sa-page .sa-cover::before, .sa-page .sa-cover::after { content: ''; position: absolute; border-radius: 50%; background: rgba(255,255,255,.12); }
    .sa-page .sa-cover::before { width: 55%; padding-top: 55%; right: -10%; top: -25%; }
    .sa-page .sa-cover::after { width: 35%; padding-top: 35%; left: -8%; bottom: -30%; }
    .sa-page .sa-cover.has-photo::before, .sa-page .sa-cover.has-photo::after { display: none; }
    .sa-page .sa-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .sa-page .sa-cover .sa-icon { position: relative; z-index: 1; }
    .sa-page .sa-cover .sa-tag { position: absolute; z-index: 2; left: .75rem; top: .75rem; }
    .sa-page .sa-tag { display: inline-block; padding: .15rem .6rem; border-radius: 999px; font-size: .75rem; background: #fff; color: var(--bs-body-color); }
    .sa-page .sa-tag.up { background: #e8eefc; color: #1d4ed8; }
    .sa-page .sa-tag.live { background: #fde68a; color: #7c2d12; }
    .sa-page .sa-tag.done { background: #f1f5f9; color: #334155; }
    .sa-page .sa-tag.draft { background: #e5e7eb; color: #374151; }
    .sa-page .sa-tag.pub { background: #dcfce7; color: #166534; }
    .sa-page .sa-tag.hid { background: #fee2e2; color: #991b1b; }
    .sa-page .sa-body { display: inline-block; padding: .15rem .6rem; border-radius: 999px; font-size: .75rem; background: #dcfce7; color: #166534; }
    .sa-page .sa-pill { display: inline-block; padding: .15rem .6rem; border-radius: 999px; font-size: .8rem; background: var(--bs-tertiary-bg); }
    .sa-page .sa-avatars { display: inline-flex; }
    .sa-page .sa-avatars img, .sa-page .sa-avatars span { width: 24px; height: 24px; border-radius: 50%; border: 2px solid #fff; object-fit: cover; margin-left: -6px; background: var(--bs-secondary-bg); display: inline-flex; align-items: center; justify-content: center; font-size: .65rem; }
    .sa-page .sa-avatars > :first-child { margin-left: 0; }
    .sa-page .sa-person { width: 36px; height: 44px; object-fit: cover; border-radius: .35rem; background: var(--bs-secondary-bg); display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); flex: none; }
    .sa-page .sa-stat { background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .85rem 1rem; height: 100%; }
    .sa-page .sa-num { font-size: 1.4rem; font-weight: 600; line-height: 1.2; }
    .sa-page .sa-lock { display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .6rem; border-radius: 999px; font-size: .75rem; background: #e8eefc; color: #1d4ed8; }
    .sa-page .sa-meta dt { font-weight: 400; color: var(--bs-secondary-color); font-size: .8rem; }
    .sa-page .sa-meta dd { font-weight: 500; margin: 0; }
    .sa-page .sa-thumb { width: 64px; height: 44px; border-radius: .4rem; flex: none; }
    .sa-page .sa-gallery img { width: 100%; aspect-ratio: 16 / 10; object-fit: cover; border-radius: .5rem; }
    .sa-page .sa-step { width: 28px; height: 28px; border-radius: 50%; background: #e8eefc; color: var(--bs-primary); display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: .85rem; flex: none; }
    .sa-page .sa-cat-SOCIAL_SERVICE { background: linear-gradient(120deg, #c62828, #ef7d57); }
    .sa-page .sa-cat-CULTURAL { background: linear-gradient(120deg, #d97706, #f5b041); }
    .sa-page .sa-cat-SPORTS { background: linear-gradient(120deg, #2e7d32, #6fbf73); }
    .sa-page .sa-cat-TALK { background: linear-gradient(120deg, #6d28d9, #a78bfa); }
    .sa-page .sa-cat-PUBLICATION { background: linear-gradient(120deg, #1d4ed8, #60a5fa); }
    .sa-page .sa-cat-OTHER, .sa-page .sa-cat- { background: linear-gradient(120deg, #0f766e, #4fb3a9); }
    .sa-page .sa-state { border-radius: .4rem; padding: .5rem .75rem; text-align: center; font-weight: 500; }
    .sa-page .sa-state-wait { background: #fef3c7; color: #92400e; }
    .sa-page .sa-state-ok { background: #dcfce7; color: #166534; }
    .sa-page .sa-state-no { background: #fee2e2; color: #991b1b; }
    .sa-page .sa-tile-link { color: inherit; text-decoration: none; }
    .sa-page .sa-tile-link:hover h2 { text-decoration: underline; }
    .sa-page .sa-tile-link:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    .sa-page .sa-progress { height: .4rem; border-radius: 999px; background: var(--bs-secondary-bg); overflow: hidden; }
    .sa-page .sa-progress > span { display: block; height: 100%; background: #15803d; }
    .sa-page .sa-dropdown { background: #fff; border: 1px solid var(--bs-border-color); border-radius: .5rem; }
    .sa-page .sa-dropdown .list-group-item { background-color: #fff; color: var(--bs-body-color); }
    .sa-page .sa-dropdown .list-group-item-action:hover, .sa-page .sa-dropdown .list-group-item-action:focus { background-color: #e8eefc; }
    @media print { .sa-noprint { display: none !important; } }
</style>
@endpush
