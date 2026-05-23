<?php
// ajax/reports_operations.php - AJAX untuk operasi laporan
require_once '../config.php';

header('Content-Type: application/json');

if (!isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$action = $_POST['action'] ?? '';
$conn = getConnection();

switch ($action) {
    case 'export_products_report':
        $start_date = $_POST['start_date'] ?? date('Y-m-01');
        $end_date = $_POST['end_date'] ?? date('Y-m-d');
        $category_id = intval($_POST['category_id'] ?? 0);
        
        // Build export query
        $export_query = "
            SELECT 
                p.name as 'Nama Produk',
                c.name as 'Kategori',
                p.price as 'Harga Satuan',
                SUM(oi.quantity) as 'Qty Terjual',
                SUM(oi.quantity * oi.price) as 'Total Omzet',
                COUNT(DISTINCT o.id) as 'Jumlah Pesanan',
                MIN(o.order_date) as 'Penjualan Pertama',
                MAX(o.order_date) as 'Penjualan Terakhir'
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN order_items oi ON p.id = oi.product_id
            LEFT JOIN orders o ON oi.order_id = o.id
            WHERE o.order_date BETWEEN '$start_date' AND '$end_date'
            AND o.status != 'cancelled'
        ";
        
        if ($category_id > 0) {
            $export_query .= " AND p.category_id = $category_id";
        }
        
        $export_query .= "
            GROUP BY p.id, p.name, c.name, p.price
            HAVING SUM(oi.quantity) > 0
            ORDER BY SUM(oi.quantity * oi.price) DESC
        ";
        
        $export_result = mysqli_query($conn, $export_query);
        $data = [];
        
        while ($row = mysqli_fetch_assoc($export_result)) {
            $data[] = [
                'Nama Produk' => $row['Nama Produk'],
                'Kategori' => $row['Kategori'],
                'Harga Satuan' => number_format($row['Harga Satuan'], 0, ',', '.'),
                'Qty Terjual' => number_format($row['Qty Terjual']),
                'Total Omzet' => number_format($row['Total Omzet'], 0, ',', '.'),
                'Jumlah Pesanan' => number_format($row['Jumlah Pesanan']),
                'Penjualan Pertama' => date('d/m/Y', strtotime($row['Penjualan Pertama'])),
                'Penjualan Terakhir' => date('d/m/Y', strtotime($row['Penjualan Terakhir']))
            ];
        }
        
        echo json_encode([
            'success' => true,
            'data' => $data,
            'filename' => 'laporan_produk_' . $start_date . '_to_' . $end_date . '.csv'
        ]);
        break;
        
    case 'export_customers_report':
        $start_date = $_POST['start_date'] ?? date('Y-m-01');
        $end_date = $_POST['end_date'] ?? date('Y-m-d');
        $customer_type = $_POST['customer_type'] ?? '';
        
        // Build export query
        $export_query = "
            SELECT 
                u.name as 'Nama Pelanggan',
                u.email as 'Email',
                u.phone as 'Telepon',
                u.address as 'Alamat',
                u.created_at as 'Tanggal Bergabung',
                COUNT(DISTINCT o.id) as 'Total Pesanan',
                SUM(o.total_amount) as 'Total Belanja',
                p.name as 'Produk Dibeli',
                c.name as 'Kategori',
                oi.quantity as 'Quantity',
                oi.price as 'Harga Satuan',
                (oi.quantity * oi.price) as 'Subtotal',
                o.order_date as 'Tanggal Pesanan'
            FROM users u
            INNER JOIN orders o ON u.id = o.user_id
            INNER JOIN order_items oi ON o.id = oi.order_id
            INNER JOIN products p ON oi.product_id = p.id
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE u.role = 'customer'
            AND o.order_date BETWEEN '$start_date' AND '$end_date'
            AND o.status != 'cancelled'
        ";
        
        // Filter by customer type if specified
        if (!empty($customer_type)) {
            if ($customer_type == 'VIP') {
                $export_query .= " AND (SELECT SUM(total_amount) FROM orders WHERE user_id = u.id AND status != 'cancelled') >= 10000000";
            } elseif ($customer_type == 'Loyal') {
                $export_query .= " AND (SELECT COUNT(*) FROM orders WHERE user_id = u.id) >= 5";
            } elseif ($customer_type == 'New') {
                $export_query .= " AND u.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
        }
        
        $export_query .= " ORDER BY u.name, o.order_date DESC";
        
        $export_result = mysqli_query($conn, $export_query);
        $data = [];
        
        while ($row = mysqli_fetch_assoc($export_result)) {
            $data[] = [
                'Nama Pelanggan' => $row['Nama Pelanggan'],
                'Email' => $row['Email'],
                'Telepon' => $row['Telepon'] ?: '-',
                'Alamat' => $row['Alamat'] ?: '-',
                'Tanggal Bergabung' => date('d/m/Y', strtotime($row['Tanggal Bergabung'])),
                'Total Pesanan' => number_format($row['Total Pesanan']),
                'Total Belanja' => number_format($row['Total Belanja'], 0, ',', '.'),
                'Produk Dibeli' => $row['Produk Dibeli'],
                'Kategori' => $row['Kategori'],
                'Quantity' => number_format($row['Quantity']),
                'Harga Satuan' => number_format($row['Harga Satuan'], 0, ',', '.'),
                'Subtotal' => number_format($row['Subtotal'], 0, ',', '.'),
                'Tanggal Pesanan' => date('d/m/Y', strtotime($row['Tanggal Pesanan']))
            ];
        }
        
        echo json_encode([
            'success' => true,
            'data' => $data,
            'filename' => 'laporan_pelanggan_' . $start_date . '_to_' . $end_date . '.csv'
        ]);
        break;
        
    case 'get_report_summary':
        $report_type = $_POST['report_type'] ?? 'products';
        $start_date = $_POST['start_date'] ?? date('Y-m-01');
        $end_date = $_POST['end_date'] ?? date('Y-m-d');
        
        if ($report_type == 'products') {
            $summary_query = "
                SELECT 
                    COUNT(DISTINCT p.id) as total_products,
                    SUM(oi.quantity) as total_quantity_sold,
                    SUM(oi.quantity * oi.price) as total_revenue,
                    COUNT(DISTINCT o.id) as total_orders
                FROM products p
                LEFT JOIN order_items oi ON p.id = oi.product_id
                LEFT JOIN orders o ON oi.order_id = o.id
                WHERE o.order_date BETWEEN '$start_date' AND '$end_date'
                AND o.status != 'cancelled'
            ";
        } else {
            $summary_query = "
                SELECT 
                    COUNT(DISTINCT u.id) as total_customers,
                    COUNT(DISTINCT o.id) as total_orders,
                    SUM(o.total_amount) as total_revenue,
                    SUM(oi.quantity) as total_items
                FROM users u
                INNER JOIN orders o ON u.id = o.user_id
                INNER JOIN order_items oi ON o.id = oi.order_id
                WHERE u.role = 'customer'
                AND o.order_date BETWEEN '$start_date' AND '$end_date'
                AND o.status != 'cancelled'
            ";
        }
        
        $summary_result = mysqli_query($conn, $summary_query);
        $summary = mysqli_fetch_assoc($summary_result);
        
        echo json_encode([
            'success' => true,
            'summary' => $summary
        ]);
        break;
        
    case 'get_top_performers':
        $report_type = $_POST['report_type'] ?? 'products';
        $start_date = $_POST['start_date'] ?? date('Y-m-01');
        $end_date = $_POST['end_date'] ?? date('Y-m-d');
        $limit = intval($_POST['limit'] ?? 10);
        
        if ($report_type == 'products') {
            $top_query = "
                SELECT 
                    p.name,
                    SUM(oi.quantity) as total_sold,
                    SUM(oi.quantity * oi.price) as total_revenue
                FROM products p
                INNER JOIN order_items oi ON p.id = oi.product_id
                INNER JOIN orders o ON oi.order_id = o.id
                WHERE o.order_date BETWEEN '$start_date' AND '$end_date'
                AND o.status != 'cancelled'
                GROUP BY p.id, p.name
                ORDER BY total_revenue DESC
                LIMIT $limit
            ";
        } else {
            $top_query = "
                SELECT 
                    u.name,
                    COUNT(DISTINCT o.id) as total_orders,
                    SUM(o.total_amount) as total_spent
                FROM users u
                INNER JOIN orders o ON u.id = o.user_id
                WHERE u.role = 'customer'
                AND o.order_date BETWEEN '$start_date' AND '$end_date'
                AND o.status != 'cancelled'
                GROUP BY u.id, u.name
                ORDER BY total_spent DESC
                LIMIT $limit
            ";
        }
        
        $top_result = mysqli_query($conn, $top_query);
        $top_performers = [];
        
        while ($row = mysqli_fetch_assoc($top_result)) {
            $top_performers[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'top_performers' => $top_performers
        ]);
        break;
        
    case 'get_category_breakdown':
        $start_date = $_POST['start_date'] ?? date('Y-m-01');
        $end_date = $_POST['end_date'] ?? date('Y-m-d');
        
        $category_query = "
            SELECT 
                c.name as category_name,
                COUNT(DISTINCT p.id) as products_count,
                SUM(oi.quantity) as total_sold,
                SUM(oi.quantity * oi.price) as total_revenue
            FROM categories c
            LEFT JOIN products p ON c.id = p.category_id
            LEFT JOIN order_items oi ON p.id = oi.product_id
            LEFT JOIN orders o ON oi.order_id = o.id
            WHERE o.order_date BETWEEN '$start_date' AND '$end_date'
            AND o.status != 'cancelled'
            GROUP BY c.id, c.name
            HAVING total_sold > 0
            ORDER BY total_revenue DESC
        ";
        
        $category_result = mysqli_query($conn, $category_query);
        $categories = [];
        
        while ($row = mysqli_fetch_assoc($category_result)) {
            $categories[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'categories' => $categories
        ]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

closeConnection($conn);
?>