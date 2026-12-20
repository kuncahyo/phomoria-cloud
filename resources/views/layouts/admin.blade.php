<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Phomoria Cloud')</title>
<style>
*{box-sizing:border-box}html,body{min-height:100%}body{margin:0;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#071c2d;color:#142b3d}a{text-decoration:none}.admin-sidebar{position:fixed;inset:0 auto 0 0;width:245px;padding:28px 18px;background:#092b45;color:#fff;z-index:20}.sidebar-brand{display:block;margin:0 12px 38px;color:#fff;font-size:21px;font-weight:800;letter-spacing:2px}.sidebar-section{margin:0 12px 10px;color:#8daabd;font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase}.sidebar-link{display:flex;align-items:center;min-height:44px;margin:4px 0;padding:0 12px;border-radius:10px;color:#c0d0db;font-size:13px}.sidebar-link:hover,.sidebar-link.active{background:rgba(255,255,255,.13);color:#fff}.sidebar-link.active{box-shadow:inset 3px 0 #55b49b}.sidebar-user{position:absolute;left:18px;right:18px;bottom:20px;padding:14px 12px;border-top:1px solid rgba(255,255,255,.14)}.sidebar-user-name{margin-bottom:10px;color:#e1ebf0;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.logout-button{width:100%;min-height:38px;border:1px solid rgba(255,255,255,.2);border-radius:9px;background:transparent;color:#d4e0e7;cursor:pointer}.admin-main{min-height:100vh;margin-left:245px}.admin-content{width:min(1180px,calc(100% - 48px));margin:0 auto}@media(max-width:760px){.admin-sidebar{width:74px;padding:20px 9px}.sidebar-brand{font-size:0;margin:0 0 28px;text-align:center}.sidebar-brand:after{content:"P";font-size:21px}.sidebar-section,.sidebar-user-name{display:none}.sidebar-link{font-size:0;justify-content:center;padding:0}.sidebar-link:before{content:"•";font-size:20px}.sidebar-user{left:8px;right:8px}.logout-button{font-size:10px}.admin-main{margin-left:74px}}
@yield('styles')
</style>
</head>
<body>
<aside class="admin-sidebar">
<a href="{{ route('admin') }}" class="sidebar-brand">PHOMORIA</a>
<div class="sidebar-section">Workspace</div>
<a href="{{ route('admin') }}" class="sidebar-link {{ request()->routeIs('admin') ? 'active' : '' }}">▦ &nbsp; Dashboard</a>
<a href="{{ route('admin.frames.index') }}" class="sidebar-link {{ request()->routeIs('admin.frames.*') ? 'active' : '' }}">▧ &nbsp; Frames</a>
<a href="{{ route('admin.devices.pricing') }}" class="sidebar-link {{ request()->routeIs('admin.devices.*') ? 'active' : '' }}">⌘ &nbsp; Harga Perangkat</a>
<a href="{{ route('admin.frames.select') }}" class="sidebar-link">▣ &nbsp; Pilih Frame</a>
<a href="{{ route('admin.frames.create') }}" class="sidebar-link">＋ &nbsp; Upload Frame</a>
<div style="height:24px"></div>
<div class="sidebar-section">Manajemen</div>
<a href="{{ route('admin.vouchers.index') }}" class="sidebar-link {{ request()->routeIs('admin.vouchers.*') ? 'active' : '' }}">◇ &nbsp; Voucher</a>
<a href="{{ route('admin.doku.index') }}" class="sidebar-link {{ request()->routeIs('admin.doku.*') ? 'active' : '' }}">◉ &nbsp; DOKU</a>
<div class="sidebar-user">
<div class="sidebar-user-name">{{ auth()->user()->name }}</div>
<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="logout-button">Logout</button></form>
</div>
</aside>
<div class="admin-main"><main class="admin-content">@yield('content')</main></div>
@yield('scripts')
</body>
</html>
