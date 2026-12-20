<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Phomoria Cloud')</title>
<style>
*{box-sizing:border-box}html,body{min-height:100%}body{margin:0;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#050609;color:#eef2f6}a{text-decoration:none}.admin-sidebar{position:fixed;inset:0 auto 0 0;width:245px;padding:28px 18px;background:#092b45;color:#fff;z-index:20}.sidebar-brand{display:block;margin:0 12px 38px;color:#fff;font-size:21px;font-weight:800;letter-spacing:2px}.sidebar-section{margin:0 12px 10px;color:#8daabd;font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase}.sidebar-link{display:flex;align-items:center;min-height:44px;margin:4px 0;padding:0 12px;border-radius:10px;color:#c0d0db;font-size:13px}.sidebar-link:hover,.sidebar-link.active{background:rgba(255,255,255,.13);color:#fff}.sidebar-link.active{box-shadow:inset 3px 0 #55b49b}.sidebar-user{position:absolute;left:18px;right:18px;bottom:20px;padding:14px 12px;border-top:1px solid rgba(255,255,255,.14)}.sidebar-user-name{margin-bottom:10px;color:#e1ebf0;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.logout-button{width:100%;min-height:38px;border:1px solid rgba(255,255,255,.2);border-radius:9px;background:transparent;color:#d4e0e7;cursor:pointer}.admin-main{min-height:100vh;margin-left:245px}.admin-content{width:min(1180px,calc(100% - 48px));margin:0 auto}.sidebar-toggle{display:none}.sidebar-backdrop{display:none}@media(max-width:760px){.admin-sidebar{width:260px;padding:24px 18px;transform:translateX(-105%);transition:transform .24s ease;box-shadow:12px 0 36px rgba(0,0,0,.35)}body.sidebar-open .admin-sidebar{transform:translateX(0)}.sidebar-toggle{display:grid;place-items:center;position:fixed;z-index:31;top:12px;left:12px;width:42px;height:42px;border:1px solid rgba(255,255,255,.16);border-radius:11px;background:#092b45;color:#fff;font-size:21px;cursor:pointer;box-shadow:0 4px 18px rgba(0,0,0,.28)}.sidebar-backdrop{position:fixed;inset:0;z-index:19;background:rgba(0,0,0,.62);border:0;padding:0}body.sidebar-open .sidebar-backdrop{display:block}.admin-main{margin-left:0}.admin-content{width:calc(100% - 28px);padding-top:66px}.sidebar-brand{margin-bottom:34px}}
@yield('styles')
</style>
</head>
<body>
<aside class="admin-sidebar" id="adminSidebar">
<a href="{{ route('admin') }}" class="sidebar-brand">PHOMORIA</a>
<div class="sidebar-section">Workspace</div>
<a href="{{ route('admin') }}" class="sidebar-link {{ request()->routeIs('admin') ? 'active' : '' }}">▦ &nbsp; Dashboard</a>
<a href="{{ route('admin.frames.index') }}" class="sidebar-link {{ request()->routeIs('admin.frames.*') ? 'active' : '' }}">▧ &nbsp; Frames</a>
<a href="{{ route('admin.devices.pricing') }}" class="sidebar-link {{ request()->routeIs('admin.devices.*') ? 'active' : '' }}">⌘ &nbsp; Harga Perangkat</a>
<a href="{{ route('admin.frames.select') }}" class="sidebar-link">▣ &nbsp; Pilih Frame</a>
<a href="{{ route('admin.frames.create') }}" class="sidebar-link">＋ &nbsp; Upload Frame</a>
<div style="height:24px"></div>
<div class="sidebar-section">Manajemen</div>
<a href="{{ route('admin.reports.index') }}" class="sidebar-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">▤ &nbsp; Report</a>
<a href="{{ route('admin.vouchers.index') }}" class="sidebar-link {{ request()->routeIs('admin.vouchers.*') ? 'active' : '' }}">◇ &nbsp; Voucher</a>
<a href="{{ route('admin.doku.index') }}" class="sidebar-link {{ request()->routeIs('admin.doku.*') ? 'active' : '' }}">◉ &nbsp; DOKU</a>
<div class="sidebar-user">
<div class="sidebar-user-name">{{ auth()->user()->name }}</div>
<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="logout-button">Logout</button></form>
</div>
</aside>
<button type="button" class="sidebar-toggle" aria-label="Buka menu" aria-expanded="false" aria-controls="adminSidebar" data-sidebar-toggle>☰</button>
<button type="button" class="sidebar-backdrop" aria-label="Tutup menu" data-sidebar-backdrop></button>
<div class="admin-main"><main class="admin-content">@yield('content')</main></div>
@yield('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');
    const sidebar = document.getElementById('adminSidebar');
    if (!toggle || !backdrop || !sidebar) return;
    const close = () => { document.body.classList.remove('sidebar-open'); toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', 'Buka menu'); };
    toggle.addEventListener('click', () => { const open = document.body.classList.toggle('sidebar-open'); toggle.setAttribute('aria-expanded', String(open)); toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu'); });
    backdrop.addEventListener('click', close);
    sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', close));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
});
</script>
</body>
</html>
