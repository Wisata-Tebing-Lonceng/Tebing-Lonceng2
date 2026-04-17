<?php
session_start();
require 'koneksi.php';

// Set header agar output selalu JSON
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan login terlebih dahulu.']);
    exit;
}

$user_id = $_SESSION['user_id'];
$nama    = $_SESSION['user_nama'];
$kesan   = trim($_POST['kesan'] ?? '');

// 1. Cek Minimal & Maksimal Karakter
if (strlen($kesan) < 5 || strlen($kesan) > 500) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ulasan harus 5 - 500 karakter.']);
    exit;
}

// 2. Cek Limit 3 Ulasan
$stmt_check = $conn->prepare("SELECT COUNT(*) as total FROM reviews WHERE user_id = ?");
$stmt_check->bind_param("i", $user_id);
$stmt_check->execute();
$res_check = $stmt_check->get_result()->fetch_assoc();

if ($res_check['total'] >= 3) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Anda sudah mengirim 3 ulasan (batas maksimal).']);
    exit;
}

// 3. Filter Kata Kasar Sisi Server
$badWords = [];
$result_words = $conn->query("SELECT word FROM bad_words");
while ($row = $result_words->fetch_assoc()) {
    $badWords[] = preg_quote($row['word'], '/'); // Quote untuk keamanan regex
}

// 4. Normalisasi input user (Ganti angka/simbol ke huruf yang mirip)
$normalizedKesan = strtolower($kesan);
$map = [
    '4' => 'a', '@' => 'a', '3' => 'e', '1' => 'i', '!' => 'i', 
    '0' => 'o', '5' => 's', '$' => 's', '7' => 't', '8' => 'b'
];
$normalizedKesan = strtr($normalizedKesan, $map);

// 5. Cek menggunakan Regex
$foundBadWord = false;
if (!empty($badWords)) {
    // Pola regex: cari kata kasar sebagai kata utuh (\b) agar "kasar" tidak memblokir "kasur"
    $pattern = '/(' . implode('|', $badWords) . ')/i';
    if (preg_match($pattern, $normalizedKesan)) {
        $foundBadWord = true;
    }
}

if ($foundBadWord) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Mohon gunakan bahasa yang sopan. Simbol atau angka menyerupai kata kasar tetap terdeteksi. 🙏']);
    exit;
}

// 6. Simpan ke Database
$stmt = $conn->prepare("INSERT INTO reviews (user_id, nama, kesan) VALUES (?, ?, ?)");
$stmt->bind_param("iss", $user_id, $nama, $kesan);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Ulasan berhasil terkirim!']);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan ke database.']);
}
$stmt->close();