<!-- Admin Sidebar -->
<aside id="adminSidebar" class="fixed top-0 left-0 h-full w-64 bg-gray-900/80 backdrop-blur-md border-r border-gray-700 flex flex-col p-5 hidden sm:flex z-40" aria-label="Sidebar Admin">

  <!-- Logo -->
  <div class="flex items-center space-x-3 mb-8">
    <img src="/assets/logo_small.png" onerror="this.onerror=null;this.src='https://cdn-icons-png.flaticon.com/512/892/892781.png'" class="w-10 h-10 rounded" alt="Logo Penjualan Kaos">
    <div>
      <h1 class="text-lg sm:text-xl font-bold text-white leading-none">Penjualan Kaos</h1>
      <p class="text-gray-400 text-xs">Dashboard Admin</p>
    </div>
  </div>

  <!-- Navigasi (scrollable tanpa scrollbar) -->
  <nav id="sidebarNav" class="flex-1 flex flex-col space-y-2 pr-1 sidebar-scroll" role="navigation" aria-label="Main navigation">

    <a href="dashboard.php" class="sidebar-link group" data-key="dashboard">
      <span class="inline-block w-7 text-center">🏠</span>
      <span class="flex-1">Dashboard</span>
    </a>

    <div class="mt-2 text-xs text-gray-400 px-3">Manajemen Pengguna</div>
    <a href="users.php" class="sidebar-link group" data-key="users">
      <span class="inline-block w-7 text-center">👥</span>
      <span class="flex-1">Pelanggan</span>
    </a>
    <a href="admins.php" class="sidebar-link group" data-key="admins">
      <span class="inline-block w-7 text-center">🛡️</span>
      <span class="flex-1">Manajemen Admin</span>
    </a>

    <div class="mt-2 text-xs text-gray-400 px-3">Produk</div>
    <a href="produk.php" class="sidebar-link group" data-key="produk">
      <span class="inline-block w-7 text-center">👕</span>
      <span class="flex-1">Produk</span>
    </a>
    <a href="produk_varian.php" class="sidebar-link group" data-key="varian">
      <span class="inline-block w-7 text-center">🏷️</span>
      <span class="flex-1">Varian (Ukuran/Warna/Stok)</span>
    </a>

    <div class="mt-2 text-xs text-gray-400 px-3">Transaksi & Pesanan</div>
    <a href="pesanan.php" class="sidebar-link group" data-key="pesanan">
      <span class="inline-block w-7 text-center">📦</span>
      <span class="flex-1">Pesanan</span>
    </a>
    <a href="pembayaran.php" class="sidebar-link group" data-key="pembayaran">
      <span class="inline-block w-7 text-center">💳</span>
      <span class="flex-1">Pembayaran</span>
    </a>

    <div class="mt-2 text-xs text-gray-400 px-3">Laporan & Lainnya</div>
    <a href="laporan.php" class="sidebar-link group" data-key="laporan">
      <span class="inline-block w-7 text-center">📊</span>
      <span class="flex-1">Laporan Penjualan</span>
    </a>
    <a href="settings.php" class="sidebar-link group" data-key="settings">
      <span class="inline-block w-7 text-center">⚙️</span>
      <span class="flex-1">Pengaturan Sistem</span>
    </a>

  </nav>

  <!-- Logout -->
  <div class="mt-auto pt-4 border-t border-gray-700">
    <a href="../logout.php" class="flex items-center justify-center gap-2 bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg transition">
      <span>🚪</span><span class="text-sm font-medium">Logout</span>
    </a>
  </div>

</aside>

<!-- Mobile Toggle -->
<button id="sidebarToggle" aria-expanded="false" aria-controls="adminSidebar" class="sm:hidden fixed top-4 left-4 z-50 bg-gray-900/80 text-white p-2 rounded-md border border-gray-700">
  <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
  </svg>
</button>

<style>
  /* Hapus scrollbar */
  .sidebar-scroll {
    overflow-y: scroll;
    scrollbar-width: none;        /* Firefox */
    -ms-overflow-style: none;     /* Edge/IE */
  }
  .sidebar-scroll::-webkit-scrollbar {
    display: none;                /* Chrome/Safari */
  }

  .sidebar-link {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .5rem .75rem;
    color: #d1d5db;
    border-radius: .5rem;
    text-decoration: none;
  }
  .sidebar-link:hover {
    background: rgba(59,130,246,0.08);
    color: #fff;
  }
  .sidebar-link.active {
    background: linear-gradient(90deg, rgba(59,130,246,0.12), rgba(14,165,233,0.03));
    color: #fff;
    box-shadow: 0 4px 18px rgba(2,6,23,0.4);
  }

  @media (min-width: 640px) {
    body.admin-has-sidebar { padding-left: 16rem; }
  }
</style>

<script>
  (function(){
    const toggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('adminSidebar');

    if (toggle && sidebar) {
      toggle.addEventListener('click', () => {
        if (sidebar.classList.contains('hidden')) {
          sidebar.classList.remove('hidden');
          sidebar.style.display = 'flex';
        } else {
          sidebar.classList.add('hidden');
          sidebar.style.display = 'none';
        }
      });
    }

    // Set active link secara otomatis
    const links = document.querySelectorAll('#sidebarNav .sidebar-link');
    const current = window.location.pathname.split('/').pop();
    links.forEach(a => {
      const target = (a.getAttribute('href') || '').split('/').pop();
      if (target === current) a.classList.add('active');
    });

    if (window.matchMedia('(min-width:640px)').matches) {
      document.body.classList.add('admin-has-sidebar');
    }
  })();
</script>
