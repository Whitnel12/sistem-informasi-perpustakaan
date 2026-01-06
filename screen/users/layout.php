<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once '../../helpers/auth_guard.php';
auth_require_user();

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$displayName = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title ?? 'User Area'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --sidebar-width: 260px;
            --sidebar-collapsed-width: 70px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #fff;
            overflow-x: hidden
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: #fff;
            z-index: 1000;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0, 0, 0, .1)
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255, 255, 255, .1);
            display: flex;
            align-items: center;
            gap: 12px
        }

        .sidebar-header i {
            font-size: 2rem;
            color: var(--primary-color)
        }

        .sidebar-header h4 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600
        }

        .sidebar-menu {
            padding: 20px 0
        }

        .menu-item {
            margin: 5px 15px
        }

        .menu-link {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255, 255, 255, .8);
            text-decoration: none;
            border-radius: 10px;
            transition: all .25s ease;
            gap: 12px
        }

        .menu-link:hover {
            background: rgba(255, 255, 255, .1);
            color: #fff
        }

        .menu-link.active {
            background: rgba(99, 102, 241, .2);
            color: var(--primary-color);
            border-left: 3px solid var(--primary-color)
        }

        .menu-link i {
            font-size: 1.2rem;
            width: 24px;
            text-align: center
        }

        .menu-section {
            margin-top: 25px;
            padding: 0 15px
        }

        .menu-section-title {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: rgba(255, 255, 255, .6);
            margin-bottom: 10px;
            padding: 0 15px;
            font-weight: 600
        }

        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh
        }

        .top-navbar {
            background: #fff;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100
        }

        .navbar-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #1e293b
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 700
        }

        .content-area {
            padding: 30px
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 25px
        }

        .data-card {
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .05);
            padding: 25px
        }

        .btn-primary-custom {
            background: var(--primary-color);
            border: none;
            color: #fff;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600
        }

        .search-input {
            border-radius: 10px
        }

        @media (max-width:768px) {
            .sidebar {
                transform: translateX(-100%)
            }

            .sidebar.show {
                transform: translateX(0)
            }

            .main-content {
                margin-left: 0
            }

            .navbar-toggle {
                display: block
            }
        }
    </style>
</head>

<body>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <i class="bi bi-book-half"></i>
            <h4>Perpustakaan</h4>
        </div>
        <nav class="sidebar-menu">
            <div class="menu-item"><a href="katalog.php" class="menu-link <?php echo ($currentPage === 'katalog.php') ? 'active' : ''; ?>"><i class="bi bi-grid"></i><span>Katalog
                        Buku</span></a></div>
            <div class="menu-item"><a href="peminjaman_saya.php" class="menu-link <?php echo ($currentPage === 'peminjaman_saya.php') ? 'active' : ''; ?>"><i
                        class="bi bi-arrow-up-circle"></i><span>Peminjaman Saya</span></a></div>
            <div class="menu-item"><a href="riwayat.php" class="menu-link <?php echo ($currentPage === 'riwayat.php') ? 'active' : ''; ?>"><i
                        class="bi bi-clock-history"></i><span>Riwayat Peminjaman</span></a></div>
            <div class="menu-item"><a href="profil.php" class="menu-link <?php echo ($currentPage === 'profil.php') ? 'active' : ''; ?>"><i
                        class="bi bi-person-circle"></i><span>Profil Saya</span></a></div>
        </nav>
    </aside>

    <div class="main-content">
        <div class="top-navbar">
            <button class="navbar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)); ?></div>
                <div>
                    <div style="font-weight:600; color:#1e293b; ">
                        <?php echo htmlspecialchars($displayName); ?></div>
                    <div style="font-size:.85rem; color:#64748b;">Member</div>
                </div>
                <a href="../../auth/logout.php" class="btn btn-sm btn-outline-danger" style="margin-left:10px"><i
                        class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </div>

        <div class="content-area">
            <?php echo $content ?? ''; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.getElementById('sidebarToggle');
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            }
        });
        const currentPage = window.location.pathname.split('/').pop();
        document.querySelectorAll('.menu-link').forEach(link => {
            if (link.getAttribute('href') === currentPage) {
                link.classList.add('active');
            }
        });
    </script>
</body>

</html>