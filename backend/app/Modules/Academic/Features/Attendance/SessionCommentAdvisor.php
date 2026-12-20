<?php
namespace App\Modules\Academic\Features\Attendance;

use App\Shared\{ApiException, Input, Store};

final class SessionCommentAdvisor
{
    public const DEFAULT_MODEL = 'gemini-4-hydrogen';
    private const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1/interactions';

    private const ALLOWED_FIELDS = [
        'hocVienId',
        'chuDe',
        'noiDung',
        'trangThaiDiemDanh',
        'diemBaiTapGiay',
        'mucTiepThu',
        'thaiDo',
        'tone',
        'coBaiTapTruoc',
        'ghiChuGiaoVien',
    ];

    private const ATTENDANCE_LABELS = [
        'co_mat' => 'Có mặt đầy đủ',
        'di_tre' => 'Đi trễ',
        'vang_co_phep' => 'Vắng có phép',
        'vang_khong_phep' => 'Vắng không phép',
    ];

    private const ATTITUDE_LABELS = [
        'tot' => 'Tốt',
        'kha' => 'Khá',
        'trung_binh' => 'Trung bình',
        'can_cai_thien' => 'Cần cải thiện',
    ];

    private const TONE_LABELS = [
        'chuan' => 'Chuẩn mực, khách quan, ngắn gọn',
        'khich_le' => 'Khích lệ, tích cực, tạo động lực cho học viên',
        'chi_tiet' => 'Chi tiết, phân tích rõ điểm mạnh và bước luyện tập cụ thể',
    ];

    public static function suggestForSession(
        array $session,
        array $students,
        array $body,
        ?callable $httpClient = null
    ): array {
        $input = self::validateInput($body);

        $target = null;
        foreach ($students as $row) {
            if ((int)$row['hoc_vien_id'] === $input['hocVienId']) {
                $target = $row;
                break;
            }
        }
        if ($target === null) {
            throw new ApiException(404, 'Học viên không thuộc ca học này.');
        }

        $attendance = $input['trangThaiDiemDanh'] ?? ($target['trang_thai_diem_danh'] ?? 'co_mat');
        $absent = in_array($attendance, ['vang_co_phep', 'vang_khong_phep'], true);

        $score = $absent
            ? null
            : ($input['diemBaiTapGiay'] ?? ($target['diem_bai_tap_giay'] !== null ? (float)$target['diem_bai_tap_giay'] : null));
        $level = $absent
            ? null
            : ($input['mucTiepThu'] ?? ($target['muc_tiep_thu'] !== null ? (int)$target['muc_tiep_thu'] : null));
        $attitude = $absent
            ? null
            : ($input['thaiDo'] ?? ($target['thai_do'] ?? null));

        $topic = $input['chuDe'] ?? trim((string)($session['chu_de_bai_hoc'] ?? ''));
        $lessonContent = $input['noiDung'] ?? trim((string)($session['noi_dung_bai_hoc'] ?? ''));

        $history = self::recentHistory(
            (int)$session['lop_id'],
            (int)$target['hoc_vien_id'],
            (string)$session['ngay'],
            (int)$session['id']
        );

        $context = [
            'hocVienId' => (int)$target['hoc_vien_id'],
            'hoTen' => (string)$target['ho_ten'],
            'tenGoi' => self::friendlyStudentName((string)$target['ho_ten']),
            'monHoc' => (string)($session['ten_mon'] ?? ''),
            'capLop' => (string)($session['ten_cap_lop'] ?? ''),
            'tenLop' => (string)($session['ten_lop'] ?? ''),
            'ngay' => (string)($session['ngay'] ?? ''),
            'chuDe' => $topic,
            'noiDung' => $lessonContent,
            'trangThaiDiemDanh' => $attendance,
            'absent' => $absent,
            'diemBaiTapGiay' => $score,
            'mucTiepThu' => $level,
            'thaiDo' => $attitude,
            'tone' => $input['tone'],
            'coBaiTapTruoc' => $input['coBaiTapTruoc'],
            'ghiChuGiaoVien' => $input['ghiChuGiaoVien'],
            'history' => $history,
        ];

        return self::generateFromContext($context, $httpClient);
    }

    public static function generateFromContext(array $ctx, ?callable $httpClient = null): array
    {
        $historyMeta = self::summarizeHistory($ctx['history'] ?? [], $ctx['diemBaiTapGiay'] ?? null);
        $ctx['historyMeta'] = $historyMeta;

        $apiKey = self::resolveApiKey();
        $model = self::resolveModel();
        $source = 'smart_template';
        $usedModel = 'rule-based-v1';
        $fallbackReason = null;
        $result = null;

        if ($apiKey !== '') {
            $gemini = self::callGemini($ctx, $apiKey, $model, $httpClient);
            if ($gemini !== null) {
                $result = $gemini;
                $source = 'gemini';
                $usedModel = $model;
            } else {
                $fallbackReason = 'api_unavailable';
            }
        } else {
            $fallbackReason = 'no_api_key';
        }

        if ($result === null) {
            $result = self::buildFallback($ctx);
        }

        $absent = !empty($ctx['absent']);
        $allowHwComment = !$absent && !empty($ctx['coBaiTapTruoc']) && ($ctx['diemBaiTapGiay'] ?? null) !== null;

        $hwComment = $allowHwComment ? self::cleanString($result['nhanXetBaiTap'] ?? null, 255) : null;
        $sessionNote = self::cleanString($result['nhanXetBuoiHoc'] ?? '', 2000) ?? '';
        $improvement = self::cleanString($result['huongCaiThien'] ?? '', 2000) ?? '';

        return [
            'hocVienId' => (int)($ctx['hocVienId'] ?? 0),
            'nhanXetBuoiHoc' => $sessionNote,
            'huongCaiThien' => $improvement,
            'nhanXetBaiTap' => $hwComment,
            'source' => $source,
            'model' => $usedModel,
            'fallbackReason' => $fallbackReason,
            'contextUsed' => [
                'tenHocVien' => (string)($ctx['tenGoi'] ?? ''),
                'monHoc' => (string)($ctx['monHoc'] ?? ''),
                'diemTruoc' => $historyMeta['prevScore'],
                'chenhLechDiem' => $historyMeta['scoreDelta'],
                'soBuoiVangGanDay' => $historyMeta['recentAbsences'],
                'coGhiChuGiaoVien' => trim((string)($ctx['ghiChuGiaoVien'] ?? '')) !== '',
            ],
        ];
    }

    public static function validateInput(array $body): array
    {
        AttendanceValidator::fields($body, self::ALLOWED_FIELDS);

        $validated = Input::validate($body, [
            'hocVienId' => ['id', true],
            'trangThaiDiemDanh' => [['co_mat', 'di_tre', 'vang_co_phep', 'vang_khong_phep'], false],
            'diemBaiTapGiay' => ['number', false],
            'mucTiepThu' => ['id', false],
            'thaiDo' => [['tot', 'kha', 'trung_binh', 'can_cai_thien'], false],
            'tone' => [['chuan', 'khich_le', 'chi_tiet'], false],
        ]);

        $score = $validated['diemBaiTapGiay'] ?? null;
        if ($score !== null && ((float)$score < 0 || (float)$score > 10)) {
            throw new ApiException(400, 'Điểm bài tập phải nằm trong khoảng 0 đến 10.');
        }

        $level = $validated['mucTiepThu'] ?? null;
        if ($level !== null && ((int)$level < 1 || (int)$level > 5)) {
            throw new ApiException(400, 'Mức tiếp thu phải từ 1 đến 5.');
        }

        $coBaiTapTruoc = false;
        if (array_key_exists('coBaiTapTruoc', $body)) {
            $coBaiTapTruoc = filter_var($body['coBaiTapTruoc'], FILTER_VALIDATE_BOOLEAN);
        }

        return [
            'hocVienId' => (int)$validated['hocVienId'],
            'chuDe' => AttendanceValidator::text($body['chuDe'] ?? null, 255),
            'noiDung' => AttendanceValidator::text($body['noiDung'] ?? null, 5000),
            'trangThaiDiemDanh' => $validated['trangThaiDiemDanh'] ?? null,
            'diemBaiTapGiay' => $score !== null ? round((float)$score, 2) : null,
            'mucTiepThu' => $level !== null ? (int)$level : null,
            'thaiDo' => $validated['thaiDo'] ?? null,
            'tone' => $validated['tone'] ?? 'chuan',
            'coBaiTapTruoc' => $coBaiTapTruoc,
            'ghiChuGiaoVien' => AttendanceValidator::text($body['ghiChuGiaoVien'] ?? null, 300),
        ];
    }

    public static function extractGeminiJson(string $rawResponse): ?array
    {
        $decoded = json_decode($rawResponse, true);
        if (!is_array($decoded)) {
            return null;
        }

        $textParts = [];
        // Interactions API v1 / v1beta steps schema
        if (!empty($decoded['steps']) && is_array($decoded['steps'])) {
            foreach ($decoded['steps'] as $step) {
                if (!is_array($step) || ($step['type'] ?? '') !== 'model_output') {
                    continue;
                }
                foreach ($step['content'] ?? [] as $part) {
                    if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                        $textParts[] = $part['text'];
                    }
                }
            }
        }
        // Compatibility fallback if gateway returns legacy outputs array
        if (!$textParts && !empty($decoded['outputs']) && is_array($decoded['outputs'])) {
            foreach ($decoded['outputs'] as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                    $textParts[] = $part['text'];
                }
            }
        }

        $joined = trim(implode("\n", $textParts));
        if ($joined === '') {
            return null;
        }

        // Strip accidental markdown code fence if present
        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $joined, $m)) {
            $joined = trim($m[1]);
        }

        $payload = json_decode($joined, true);
        if (!is_array($payload)) {
            return null;
        }

        $note = self::cleanString($payload['nhanXetBuoiHoc'] ?? null, 2000);
        $improve = self::cleanString($payload['huongCaiThien'] ?? null, 2000);
        if ($note === null || $improve === null) {
            return null;
        }

        return [
            'nhanXetBuoiHoc' => $note,
            'huongCaiThien' => $improve,
            'nhanXetBaiTap' => self::cleanString($payload['nhanXetBaiTap'] ?? null, 255),
        ];
    }

    public static function buildGeminiRequestPayload(array $ctx, string $model): array
    {
        $toneKey = $ctx['tone'] ?? 'chuan';
        $toneGuide = self::TONE_LABELS[$toneKey] ?? self::TONE_LABELS['chuan'];
        $attLabel = self::ATTENDANCE_LABELS[$ctx['trangThaiDiemDanh'] ?? 'co_mat'] ?? 'Có mặt';
        $attitudeLabel = isset($ctx['thaiDo']) && isset(self::ATTITUDE_LABELS[$ctx['thaiDo']])
            ? self::ATTITUDE_LABELS[$ctx['thaiDo']]
            : 'Chưa đánh giá';
        $meta = $ctx['historyMeta'] ?? ['prevScore' => null, 'scoreDelta' => null, 'recentAbsences' => 0];

        $lines = [
            'Thông tin buổi học:',
            '- Học viên: ' . ($ctx['tenGoi'] ?: 'Học viên'),
            '- Môn / Khối: ' . trim(($ctx['monHoc'] ?? '') . ' ' . ($ctx['capLop'] ?? '')),
            '- Chủ đề buổi học: ' . (($ctx['chuDe'] ?? '') !== '' ? $ctx['chuDe'] : 'Chưa ghi cụ thể'),
            '- Điểm danh: ' . $attLabel,
        ];
        if (!empty($ctx['noiDung'])) {
            $lines[] = '- Tóm tắt nội dung dạy: ' . mb_substr((string)$ctx['noiDung'], 0, 350);
        }
        if (empty($ctx['absent'])) {
            $lines[] = '- Mức tiếp thu (1–5): ' . (($ctx['mucTiepThu'] ?? null) !== null ? $ctx['mucTiepThu'] . '/5' : 'Chưa chọn');
            $lines[] = '- Thái độ học tập: ' . $attitudeLabel;
            if (($ctx['diemBaiTapGiay'] ?? null) !== null) {
                $scoreLine = '- Điểm bài tập buổi trước: ' . self::fmtScore((float)$ctx['diemBaiTapGiay']) . '/10';
                if ($meta['prevScore'] !== null && $meta['scoreDelta'] !== null) {
                    $sign = $meta['scoreDelta'] > 0 ? '+' : '';
                    $scoreLine .= sprintf(' (buổi trước %s/10, chênh lệch %s%s điểm)', self::fmtScore($meta['prevScore']), $sign, self::fmtScore($meta['scoreDelta']));
                }
                $lines[] = $scoreLine;
            }
        }
        if (($meta['recentAbsences'] ?? 0) > 0) {
            $lines[] = '- Lưu ý chuyên cần: Vắng ' . $meta['recentAbsences'] . ' buổi trong 3 buổi gần nhất.';
        }
        $teacherHint = trim((string)($ctx['ghiChuGiaoVien'] ?? ''));
        if ($teacherHint !== '') {
            $lines[] = '- Ghi chú riêng của giáo viên (ƯU TIÊN CAO NHẤT — viết lại toàn bộ nhanXetBuoiHoc, huongCaiThien và nhanXetBaiTap xoay quanh ghi chú này; nếu ghi chú viết không dấu, viết tắt hoặc mang tính phê bình thẳng thắn, hãy diễn đạt lại thành lời nhận xét sư phạm lịch sự, tôn trọng phụ huynh, tuyệt đối không lặp nguyên văn từ ngữ nặng nề và không viết câu khen mâu thuẫn với ghi chú): ' . $teacherHint;
        }
        $lines[] = '- Phong cách mong muốn: ' . $toneGuide;

        $needHwComment = empty($ctx['absent']) && !empty($ctx['coBaiTapTruoc']) && ($ctx['diemBaiTapGiay'] ?? null) !== null;
        $lines[] = $needHwComment
            ? '- Yêu cầu: Trả về đủ 3 trường nhanXetBuoiHoc (2–3 câu), huongCaiThien (1–2 câu cụ thể), nhanXetBaiTap (1 câu ngắn ≤ 220 ký tự).'
            : '- Yêu cầu: Trả về nhanXetBuoiHoc (2–3 câu), huongCaiThien (1–2 câu cụ thể), nhanXetBaiTap đặt null.';

        return [
            'model' => $model,
            'store' => false,
            'system_instruction' => 'Bạn là trợ lý sư phạm của trung tâm gia sư EduCenter tại Việt Nam. Viết nhận xét gửi phụ huynh bằng tiếng Việt tự nhiên, tôn trọng, mang tính xây dựng, bám sát dữ liệu buổi học và tuyệt đối không bịa điểm số hoặc nội dung không có trong dữ liệu.',
            'input' => implode("\n", $lines),
            'generation_config' => [
                'temperature' => 0.45,
                'max_output_tokens' => 512,
            ],
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'nhanXetBuoiHoc' => [
                            'type' => 'string',
                            'description' => 'Nhận xét tổng quan về tình hình học tập của học viên trong buổi học (2-3 câu, tiếng Việt).',
                        ],
                        'huongCaiThien' => [
                            'type' => 'string',
                            'description' => 'Gợi ý hướng cải thiện hoặc kế hoạch ôn luyện cụ thể cho buổi tiếp theo (1-2 câu, tiếng Việt).',
                        ],
                        'nhanXetBaiTap' => [
                            'type' => ['string', 'null'],
                            'description' => 'Nhận xét ngắn về bài tập buổi trước (tối đa 220 ký tự) hoặc null nếu không chấm bài.',
                        ],
                    ],
                    'required' => ['nhanXetBuoiHoc', 'huongCaiThien'],
                ],
            ],
        ];
    }

    private static function callGemini(array $ctx, string $apiKey, string $model, ?callable $httpClient): ?array
    {
        $payload = self::buildGeminiRequestPayload($ctx, $model);
        $url = trim((string)(getenv('GEMINI_API_BASE_URL') ?: '')) ?: self::DEFAULT_BASE_URL;

        try {
            if ($httpClient !== null) {
                $response = $httpClient($url, $payload, $apiKey);
                if (!is_array($response) || (int)($response['status'] ?? 0) < 200 || (int)($response['status'] ?? 0) >= 300) {
                    return null;
                }
                return self::extractGeminiJson((string)($response['body'] ?? ''));
            }

            if (!function_exists('curl_init')) {
                return null;
            }

            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey,
                ],
                CURLOPT_POSTFIELDS => $jsonBody,
            ]);
            $raw = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (!is_string($raw) || $status < 200 || $status >= 300) {
                return null;
            }

            return self::extractGeminiJson($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function buildFallback(array $ctx): array
    {
        $name = 'Em ' . ($ctx['tenGoi'] ?: 'học viên');
        $subject = trim((string)($ctx['monHoc'] ?? ''));
        $topic = trim((string)($ctx['chuDe'] ?? ''));
        $topicPhrase = $topic !== '' ? 'chuyên đề "' . $topic . '"' : ($subject !== '' ? 'nội dung môn ' . $subject : 'bài học hôm nay');
        $attendance = (string)($ctx['trangThaiDiemDanh'] ?? 'co_mat');
        $score = $ctx['diemBaiTapGiay'] ?? null;
        $level = $ctx['mucTiepThu'] ?? null;
        $attitude = $ctx['thaiDo'] ?? null;
        $tone = (string)($ctx['tone'] ?? 'chuan');
        $meta = $ctx['historyMeta'] ?? ['prevScore' => null, 'scoreDelta' => null, 'recentAbsences' => 0];
        $teacherHint = trim((string)($ctx['ghiChuGiaoVien'] ?? ''));
        $hintBuckets = $teacherHint !== '' ? self::parseTeacherHint($teacherHint) : null;

        if ($attendance === 'vang_co_phep') {
            $note = "{$name} nghỉ học có phép trong buổi học về {$topicPhrase}. Giáo viên đã cập nhật tài liệu buổi học để gia đình và em tiện theo dõi.";
            if (($meta['recentAbsences'] ?? 0) >= 1) {
                $note .= ' Thời gian gần đây em nghỉ nhiều buổi nên cần theo sát để không hụt kiến thức nền.';
            }
            if ($hintBuckets !== null) {
                $hintSummary = self::summarizeHintInline($hintBuckets);
                if ($hintSummary !== '') {
                    $note .= ' Ghi nhận từ giáo viên: ' . $hintSummary . '.';
                }
            }
            $improve = $tone === 'chi_tiet'
                ? "Đề nghị {$name} xem lại tài liệu {$topicPhrase}, tự làm các ví dụ mẫu và báo Giáo vụ nếu cần xếp buổi học bù cá nhân trước buổi kế tiếp."
                : "Em nên xem lại tài liệu {$topicPhrase} ở nhà và trao đổi sớm với giáo viên nếu có phần chưa rõ.";
            if ($hintBuckets && !empty($hintBuckets['actions'])) {
                $improve .= ' Cụ thể, em nên ' . self::joinClauses($hintBuckets['actions'], 'action') . '.';
            }
            return [
                'nhanXetBuoiHoc' => $note,
                'huongCaiThien' => $improve,
                'nhanXetBaiTap' => null,
            ];
        }

        if ($attendance === 'vang_khong_phep') {
            $note = "{$name} vắng mặt không phép trong buổi học về {$topicPhrase}. Trung tâm kính báo để phụ huynh nắm thông tin chuyên cần của em.";
            if ($hintBuckets !== null) {
                $hintSummary = self::summarizeHintInline($hintBuckets);
                if ($hintSummary !== '') {
                    $note .= ' Ghi nhận từ giáo viên: ' . $hintSummary . '.';
                }
            }
            $improve = "Gia đình vui lòng phối hợp nhắc {$name} ôn bù lại kiến thức {$topicPhrase} và thông báo trước với Giáo vụ khi có việc bận đột xuất.";
            if ($hintBuckets && !empty($hintBuckets['actions'])) {
                $improve .= ' Đồng thời nhắc em ' . self::joinClauses($hintBuckets['actions'], 'action') . '.';
            }
            return [
                'nhanXetBuoiHoc' => $note,
                'huongCaiThien' => $improve,
                'nhanXetBaiTap' => null,
            ];
        }

        $scoreStr = $score !== null ? self::fmtScore((float)$score) : null;
        $trendSentence = '';
        $shortTrend = '';
        if ($score !== null && $meta['scoreDelta'] !== null) {
            $delta = (float)$meta['scoreDelta'];
            if ($delta >= 0.5) {
                $trendSentence = ' (tăng ' . self::fmtScore($delta) . ' điểm so với buổi trước, tiến bộ rõ rệt)';
                $shortTrend = ' (+' . self::fmtScore($delta) . 'đ so với buổi trước)';
            } elseif ($delta <= -0.5) {
                $trendSentence = ' (giảm ' . self::fmtScore(abs($delta)) . ' điểm so với buổi trước, cần rà soát lại lỗi sai)';
                $shortTrend = ' (-' . self::fmtScore(abs($delta)) . 'đ so với buổi trước)';
            } else {
                $trendSentence = ' (giữ phong độ ổn định so với buổi trước)';
                $shortTrend = ' (ổn định so với buổi trước)';
            }
        }

        // Teacher-note-first mode: whenever the teacher enters a specific hint for this student,
        // rewrite the entire feedback around that hint so individual re-suggestion always responds clearly
        // and never contradicts the teacher's note with stale generic praise.
        if ($hintBuckets !== null) {
            return self::buildHintDrivenFallback($ctx, $hintBuckets, $name, $topicPhrase, $attendance, $score, $scoreStr, $trendSentence, $shortTrend, $level, $attitude, $tone);
        }

        $noteParts = [];
        if ($attendance === 'di_tre') {
            $noteParts[] = "{$name} đến lớp hơi muộn nhưng đã nhanh chóng bắt nhịp với {$topicPhrase}.";
        } else {
            if ($tone === 'khich_le') {
                $noteParts[] = "{$name} tham gia đầy đủ buổi học và có tinh thần cố gắng đáng khen khi học {$topicPhrase}.";
            } else {
                $noteParts[] = "{$name} tham gia đầy đủ buổi học về {$topicPhrase}.";
            }
        }

        // Comprehension & attitude observation
        if ($level !== null) {
            if ($level >= 5) {
                $noteParts[] = $tone === 'khich_le'
                    ? 'Em tiếp thu rất nhanh (5/5), nắm chắc trọng tâm và vận dụng linh hoạt ngay trên lớp.'
                    : 'Mức độ tiếp thu xuất sắc (5/5), nắm vững kiến thức trọng tâm và giải tốt các bài vận dụng.';
            } elseif ($level === 4) {
                $noteParts[] = 'Em tiếp thu tốt (4/5), hiểu rõ phương pháp và hoàn thành tốt phần luyện tập trên lớp.';
            } elseif ($level === 3) {
                $noteParts[] = 'Em nắm được các ý chính của bài (3/5), tuy nhiên cần thêm thời gian thực hành để thao tác chắc tay hơn.';
            } elseif ($level === 2) {
                $noteParts[] = 'Em còn lúng túng ở một số bước biến đổi (2/5), cần giáo viên gợi ý mới hoàn thành trọn vẹn bài tập.';
            } else {
                $noteParts[] = 'Em gặp nhiều khó khăn khi tiếp cận kiến thức mới (1/5), cần củng cố lại phần kiến thức nền tảng liên quan.';
            }
        }

        if ($attitude === 'tot') {
            $noteParts[] = 'Thái độ học tập nghiêm túc, tập trung và chủ động tương tác trong giờ.';
        } elseif ($attitude === 'kha') {
            $noteParts[] = 'Thái độ học tập khá ổn định, chú ý nghe giảng và hợp tác tốt.';
        } elseif ($attitude === 'trung_binh') {
            $noteParts[] = 'Đôi lúc còn hơi mất tập trung, cần giáo viên nhắc nhở để duy trì nhịp làm bài.';
        } elseif ($attitude === 'can_cai_thien') {
            $noteParts[] = 'Cần cải thiện tính chủ động và sự tập trung trong giờ học để đạt hiệu quả cao hơn.';
        }

        // Score + trend observation
        $hwComment = null;
        if ($score !== null && $scoreStr !== null) {
            if ($tone === 'chi_tiet' || $level === null) {
                $noteParts[] = "Bài tập về nhà đạt {$scoreStr}/10{$trendSentence}.";
            }

            if (!empty($ctx['coBaiTapTruoc'])) {
                if ($score >= 9.0) {
                    $hwComment = "Hoàn thành bài tập rất tốt ({$scoreStr}/10){$trendSentence}, trình bày rõ ràng và chính xác.";
                } elseif ($score >= 8.0) {
                    $hwComment = "Làm bài khá chắc ({$scoreStr}/10){$trendSentence}, chỉ còn vài chi tiết nhỏ cần soát kỹ hơn.";
                } elseif ($score >= 6.5) {
                    $hwComment = "Đạt mức khá ({$scoreStr}/10){$trendSentence}, đã nắm dạng cơ bản nhưng còn sai sót ở câu vận dụng.";
                } elseif ($score >= 5.0) {
                    $hwComment = "Hoàn thành mức trung bình ({$scoreStr}/10){$trendSentence}, cần luyện thêm dạng cơ bản và kiểm tra lại bước tính.";
                } else {
                    $hwComment = "Kết quả bài tập còn thấp ({$scoreStr}/10){$trendSentence}, cần làm lại các câu sai theo hướng dẫn của giáo viên.";
                }
            }
        }

        // Improvement plan
        $improveParts = [];
        if ($attendance === 'di_tre') {
            $improveParts[] = 'Sắp xếp thời gian vào lớp đúng giờ để không bỏ lỡ phần mở đầu và sửa bài tập.';
        }
        if (($score !== null && $score < 6.5) || ($level !== null && $level <= 2)) {
            $improveParts[] = $tone === 'chi_tiet'
                ? "Ôn lại lý thuyết cốt lõi của {$topicPhrase}, làm lại các câu bị sai và hoàn thành đủ bài tập cơ bản trước khi nâng độ khó."
                : "Cần ôn kỹ lại lý thuyết nền của {$topicPhrase} và làm lại các dạng bài cơ bản để nắm chắc phương pháp.";
        } elseif (($score !== null && $score >= 8.5) && ($level === null || $level >= 4)) {
            $improveParts[] = $tone === 'khich_le'
                ? "Tiếp tục phát huy phong độ tốt hiện tại và thử sức thêm các câu vận dụng nâng cao của {$topicPhrase}."
                : "Duy trì nhịp học đều đặn và tăng cường luyện thêm các dạng bài nâng cao, tối ưu tốc độ làm bài.";
        } else {
            $improveParts[] = $tone === 'chi_tiet'
                ? "Hệ thống lại công thức/ý chính của {$topicPhrase}, làm đầy đủ bài tập giao về nhà và kiểm tra kỹ bước trình bày trước khi nộp."
                : "Ôn lại trọng tâm {$topicPhrase} và hoàn thành đều đặn bài tập luyện tập trước buổi học tới.";
        }
        if ($attitude === 'trung_binh' || $attitude === 'can_cai_thien') {
            $improveParts[] = 'Rèn thêm thói quen ghi chép ngắn gọn và chủ động đặt câu hỏi ngay khi gặp vướng mắc.';
        }

        return [
            'nhanXetBuoiHoc' => implode(' ', $noteParts),
            'huongCaiThien' => implode(' ', $improveParts),
            'nhanXetBaiTap' => $hwComment !== null ? self::cleanString($hwComment, 255) : null,
        ];
    }

    private static function buildHintDrivenFallback(
        array $ctx,
        array $hintBuckets,
        string $name,
        string $topicPhrase,
        string $attendance,
        ?float $score,
        ?string $scoreStr,
        string $trendSentence,
        string $shortTrend,
        ?int $level,
        ?string $attitude,
        string $tone
    ): array {
        $strengths = $hintBuckets['strengths'] ?? [];
        $weaknesses = $hintBuckets['weaknesses'] ?? [];
        $actions = $hintBuckets['actions'] ?? [];
        $observations = $hintBuckets['observations'] ?? [];
        $hasSevere = !empty($hintBuckets['hasSevereWeakness']);
        $hasWeakness = !empty($weaknesses);
        $hasStrength = !empty($strengths);
        $hasAction = !empty($actions);
        $hasObs = !empty($observations);

        $noteParts = [];
        $improveParts = [];
        $hwComment = null;

        $nameLower = 'em ' . ($ctx['tenGoi'] ?: 'học viên');
        $latePrefix = $attendance === 'di_tre' ? ' (vào lớp hơi muộn)' : '';

        if ($hasStrength && $hasWeakness) {
            $strText = self::joinClauses($strengths, 'subject');
            $weakText = self::joinClauses($weaknesses, 'weakness');
            $noteParts[] = "Trong buổi học về {$topicPhrase}{$latePrefix}, điểm nổi bật là {$nameLower} {$strText}; tuy nhiên, giáo viên lưu ý em vẫn còn {$weakText}.";
        } elseif ($hasWeakness) {
            $weakText = self::joinClauses($weaknesses, 'weakness');
            if ($hasSevere) {
                $noteParts[] = "Trong buổi học về {$topicPhrase}{$latePrefix}, giáo viên nhận thấy {$nameLower} {$weakText}.";
                if ($tone === 'chi_tiet') {
                    $noteParts[] = 'Giáo viên đã hướng dẫn chậm từng bước trên lớp để em nắm lại trọng tâm bài học và theo kịp tiến độ chung.';
                }
            } else {
                $noteParts[] = "Trong buổi học về {$topicPhrase}{$latePrefix}, giáo viên ghi nhận {$nameLower} vẫn còn {$weakText}.";
            }
        } elseif ($hasStrength) {
            $strText = self::joinClauses($strengths, 'subject');
            $noteParts[] = $tone === 'khich_le'
                ? "Trong buổi học về {$topicPhrase}{$latePrefix}, điểm rất đáng khen là {$nameLower} {$strText}."
                : "Trong buổi học về {$topicPhrase}{$latePrefix}, điểm nổi bật là {$nameLower} {$strText}.";
        } elseif ($hasObs) {
            $obsText = self::joinClauses($observations, 'plain');
            $noteParts[] = "Trong buổi học về {$topicPhrase}{$latePrefix}, giáo viên ghi nhận cụ thể về {$nameLower}: {$obsText}.";
            $observations = [];
        } elseif ($hasAction) {
            $actText = self::joinClauses($actions, 'action');
            $noteParts[] = "Trong buổi học về {$topicPhrase}{$latePrefix}, {$nameLower} theo dõi bài ở mức cơ bản và giáo viên lưu ý trọng tâm buổi tới em cần {$actText}.";
        }

        if (!empty($observations)) {
            $obsText = self::joinClauses($observations, 'plain');
            $noteParts[] = "Ngoài ra, giáo viên ghi nhận thêm: {$obsText}.";
        }

        // Only weave score / level context when it does NOT contradict the teacher's remedial note
        if ($score !== null && $scoreStr !== null) {
            if ($hasSevere) {
                $noteParts[] = "Điểm bài tập buổi trước ghi nhận {$scoreStr}/10{$shortTrend}, tuy nhiên em cần bám sát lại kiến thức trên lớp để tránh hổng bài.";
            } elseif ($hasWeakness) {
                $noteParts[] = "Bài tập buổi trước đạt {$scoreStr}/10{$shortTrend}, cần rà soát kỹ các lỗi giáo viên đã lưu ý để giữ phong độ ổn định.";
            } else {
                $noteParts[] = "Bài tập về nhà đạt {$scoreStr}/10{$trendSentence}.";
            }

            if (!empty($ctx['coBaiTapTruoc'])) {
                if ($hasSevere) {
                    $hwComment = "Ghi nhận điểm bài tập {$scoreStr}/10; lưu ý em cần củng cố lại kiến thức nền và rà soát kỹ từng bước theo nhắc nhở của giáo viên.";
                } elseif ($hasWeakness) {
                    $firstWeak = self::joinClauses(array_slice($weaknesses, 0, 1), 'weakness');
                    $hwComment = "Đạt {$scoreStr}/10{$shortTrend}; lưu ý khắc phục tình trạng {$firstWeak}.";
                } elseif ($hasStrength) {
                    $firstStr = self::joinClauses(array_slice($strengths, 0, 1), 'subject');
                    $hwComment = "Đạt {$scoreStr}/10{$shortTrend}; điểm tốt là em {$firstStr}.";
                } else {
                    $hwComment = "Ghi nhận bài tập đạt {$scoreStr}/10{$shortTrend}; xem thêm ghi chú cụ thể của giáo viên ở nhận xét buổi học.";
                }
            }
        } elseif (!$hasWeakness && $level !== null) {
            if ($level >= 4) {
                $noteParts[] = "Mức độ tiếp thu chung trên lớp đạt {$level}/5, nắm khá chắc nội dung trọng tâm.";
            } elseif ($level === 3) {
                $noteParts[] = 'Mức độ tiếp thu đạt 3/5, cần thêm thời gian thực hành để thao tác chắc tay hơn.';
            } else {
                $noteParts[] = "Mức độ tiếp thu hiện ở mức {$level}/5, cần được hướng dẫn kỹ lại các bước cơ bản.";
            }
        }

        // Build improvement plan strictly centered on teacher's hint
        if ($attendance === 'di_tre') {
            $improveParts[] = 'Sắp xếp thời gian vào lớp đúng giờ hơn để theo dõi đầy đủ từ đầu buổi.';
        }
        if ($hasAction) {
            $actText = self::joinClauses($actions, 'action');
            $improveParts[] = "Ưu tiên cho buổi tới: em nên {$actText}.";
        }
        if ($hasWeakness) {
            if ($hasSevere) {
                $improveParts[] = "Gia đình vui lòng phối hợp nhắc {$nameLower} ôn lại kiến thức nền tảng của {$topicPhrase}, làm lại các dạng bài cơ bản từng bước và chủ động hỏi giáo viên ngay khi gặp chỗ chưa hiểu.";
            } else {
                $weakText = self::joinClauses($weaknesses, 'weakness');
                $improveParts[] = "Chú ý rà soát cẩn thận từng bước khi làm bài {$topicPhrase} để sớm khắc phục tình trạng {$weakText}.";
            }
        } elseif (!$hasAction) {
            if ($hasStrength) {
                $firstStr = self::joinClauses(array_slice($strengths, 0, 1), 'subject');
                $improveParts[] = "Tiếp tục phát huy điểm mạnh ({$firstStr}) và luyện thêm các bài vận dụng của {$topicPhrase} trong buổi tới.";
            } else {
                $improveParts[] = "Giáo viên sẽ tiếp tục theo sát theo ghi nhận trên để {$nameLower} giữ vững tiến độ với {$topicPhrase} trong buổi tới.";
            }
        }

        return [
            'nhanXetBuoiHoc' => implode(' ', $noteParts),
            'huongCaiThien' => implode(' ', $improveParts),
            'nhanXetBaiTap' => $hwComment !== null ? self::cleanString($hwComment, 255) : null,
        ];
    }

    private static function summarizeHintInline(array $hintBuckets): string
    {
        $parts = [];
        foreach (['observations', 'weaknesses', 'strengths', 'actions'] as $key) {
            if (!empty($hintBuckets[$key])) {
                $mode = $key === 'actions' ? 'action' : ($key === 'weaknesses' ? 'weakness' : ($key === 'strengths' ? 'subject' : 'plain'));
                $parts[] = self::joinClauses($hintBuckets[$key], $mode);
            }
        }
        return implode('; ', array_filter($parts));
    }

    public static function parseTeacherHint(string $rawHint): array
    {
        $normalized = trim((string)preg_replace('/\s+/u', ' ', $rawHint));
        $chunks = preg_split('/[,;\n]+|\s+-\s+|\.\s+/u', $normalized) ?: [];
        $clauses = [];
        foreach ($chunks as $chunk) {
            $chunk = trim($chunk, " \t\n\r\0\x0B-•*.,;");
            if ($chunk === '') {
                continue;
            }
            // Split contrasting phrases (accented or unaccented) like "lam nhanh nhung hay nham dau tru"
            $subParts = preg_split('/\s+(?:nhưng\s+mà|nhưng|tuy\s+nhiên|nhung\s+ma|nhung|tuy\s+nhien)\s+/iu', $chunk) ?: [$chunk];
            foreach ($subParts as $sub) {
                $sub = trim($sub, " \t\n\r\0\x0B-•*.,;");
                if ($sub !== '') {
                    $clauses[] = $sub;
                }
            }
        }

        $buckets = [
            'strengths' => [],
            'weaknesses' => [],
            'actions' => [],
            'observations' => [],
            'hasSevereWeakness' => false,
        ];

        foreach ($clauses as $clause) {
            $classified = self::classifyAndPolishClause($clause);
            $buckets[$classified['bucket']][] = $classified['text'];
            if (!empty($classified['severe'])) {
                $buckets['hasSevereWeakness'] = true;
            }
        }

        return $buckets;
    }

    /**
     * Classify a teacher note clause (accented or unaccented Vietnamese) and convert blunt/slang
     * shorthand into respectful pedagogical Vietnamese suitable for parents.
     *
     * @return array{bucket:string, text:string, severe:bool}
     */
    private static function classifyAndPolishClause(string $clause): array
    {
        $folded = self::foldVi($clause);

        // 1. Severe / blunt / colloquial negative shorthand -> respectful pedagogical rephrasing
        // Check sleepy/tired phrases before standalone "ngu" so "ngủ gật" / "buồn ngủ" is never misread
        if (preg_match('/(^|\s)(buon\s+ngu|ngu\s+gat|hay\s+ngu|ngu\s+trong\s+gio)(\s|$)/', $folded)) {
            return ['bucket' => 'weaknesses', 'text' => 'có biểu hiện mệt mỏi, buồn ngủ trong giờ học nên giảm tập trung', 'severe' => true];
        }

        $hasAccentedSleepWord = (bool)preg_match('/(^|\s)ng[ủũụ](\s|$)/iu', $clause);
        $severeMap = [
            '/(^|\s)(hoc\s+ngu|hoc\s+dot|qua\s+ngu|qua\s+dot|dot|khong\s+biet\s+gi|k\s+biet\s+gi|ko\s+biet\s+gi|khong\s+hieu\s+gi|ko\s+hieu\s+gi|mat\s+goc|hong\s+kien\s+thuc|hong\s+nen)(\s|$)/' =>
                'gặp nhiều khó khăn trong việc tiếp thu bài mới và đang hổng một số kiến thức nền tảng',
            '/(^|\s)(luoi\s+hoc|luoi\s+lam\s+bai|luoi\s+nhac|luoi|khong\s+chiu\s+hoc|ko\s+chiu\s+hoc)(\s|$)/' =>
                'chưa thật sự chủ động và cần rèn thói quen tự học đều đặn hơn',
            '/(^|\s)(quay\s+pha|pha\s+lop|nghich\s+ngom|nghich|mat\s+trat\s+tu|noi\s+chuyen\s+rieng|hay\s+noi\s+chuyen|noi\s+chuyen|bam\s+dien\s+thoai|choi\s+game|mat\s+tap\s+trung|khong\s+tap\s+trung|ko\s+tap\s+trung|k\s+tap\s+trung|lo\s+la)(\s|$)/' =>
                'còn mất tập trung trong giờ học, cần rèn thêm kỷ luật và sự chú ý khi nghe giảng',
            '/(^|\s)(khong\s+lam\s+bai|ko\s+lam\s+bai|k\s+lam\s+bai|chua\s+lam\s+bai|khong\s+lam\s+btvn|chua\s+lam\s+btvn|quen\s+lam\s+bai|bo\s+bai\s+tap)(\s|$)/' =>
                'chưa hoàn thành đầy đủ bài tập về nhà được giao',
            '/(^|\s)(hoc\s+yeu|hoc\s+kem|qua\s+yeu|qua\s+kem|tiep\s+thu\s+cham|hieu\s+cham|cham\s+hieu)(\s|$)/' =>
                'tiếp thu kiến thức mới còn chậm và cần giáo viên hướng dẫn kỹ từng bước',
            '/(^|\s)(lam\s+au|trinh\s+bay\s+au|cau\s+tha|viet\s+xau|trinh\s+bay\s+xau|lam\s+voi)(\s|$)/' =>
                'trình bày bài làm còn vội vàng, thiếu cẩn thận ở các bước biến đổi',
        ];
        if (!$hasAccentedSleepWord && preg_match('/(^|\s)ngu(\s|$)/', $folded)) {
            return ['bucket' => 'weaknesses', 'text' => 'gặp nhiều khó khăn trong việc tiếp thu bài mới và đang hổng một số kiến thức nền tảng', 'severe' => true];
        }
        foreach ($severeMap as $pattern => $polished) {
            if (preg_match($pattern, $folded)) {
                return ['bucket' => 'weaknesses', 'text' => $polished, 'severe' => true];
            }
        }

        // 2. Action cues (avoid confusing "cẩn thận" / "ổn định" with "cần" / "ôn")
        $actionPattern = '/(^|\s)(can(?!\s+than\b)|nen|luyen|on\s+(?:lai|them|tap|bai|ky|kien|cong|ly)|lam\s+them|xem\s+lai|hoc\s+thuoc|ren|bo\s+sung|cung\s+co|khac\s+phuc|nhac|doc\s+ky|kiem\s+tra\s+lai|tap\s+trung\s+vao)(\s|$)/';
        if (preg_match($actionPattern, $folded)) {
            return ['bucket' => 'actions', 'text' => self::restoreUnaccentedSnippet($clause, $folded), 'severe' => false];
        }

        // 3. Positive idioms whose folded ASCII collides with weakness words ("chăm chỉ", "chịu khó", "trả lời tốt", "ghi chép cẩn thận")
        if (preg_match('/(^|\s)(chăm|cham\s+(?:chi|hoc|ngoan)|chiu\s+kho|ghi\s+chep\s+(?:day\s+du|can\s+than|tot|sach)|tra\s+loi\s+(?:tot|nhanh|dung|hay))(\s|$)/iu', $clause)
            || preg_match('/(^|\s)(cham\s+(?:chi|hoc|ngoan)|chiu\s+kho|ghi\s+chep\s+(?:day\s+du|can\s+than|tot|sach)|tra\s+loi\s+(?:tot|nhanh|dung|hay))(\s|$)/', $folded)) {
            return ['bucket' => 'strengths', 'text' => self::restoreUnaccentedSnippet($clause, $folded), 'severe' => false];
        }

        // 4. Regular weakness cues (homograph-safe on folded ASCII)
        $weaknessPattern = '/(^|\s)(nham|quen(?!\s+thuoc\b)|sai|cham(?!\s+(?:chi|hoc|ngoan)\b)|yeu(?!\s+thich\b)|chua|hong|kho(?!\s+khan\s+khong)|(?<!tra\s)loi|thieu|voi\s+vang|lung\s+tung|lam\s+tat|run|ngai|hay\s+chep|hoi\s+(?:cham|yeu|voi|kem|lung|sot|thieu|met)|kem(?!\s+1)|hay\s+bo|bo\s+sot|khong\s+hieu|ko\s+hieu|chua\s+hieu|chua\s+vung|chua\s+thuoc|hay\s+sai)(\s|$)/';
        if (preg_match($weaknessPattern, $folded) || preg_match('/(^|\s)vội(\s|$)/iu', $clause)) {
            $isSevere = (bool)preg_match('/(^|\s)(yeu(?!\s+thich\b)|kem(?!\s+1)|hong|khong\s+hieu|ko\s+hieu|chua\s+hieu)(\s|$)/', $folded);
            return ['bucket' => 'weaknesses', 'text' => self::restoreUnaccentedSnippet($clause, $folded), 'severe' => $isSevere];
        }

        // 5. Strength cues (matched on folded ASCII)
        $strengthPattern = '/(^|\s)(tot|gioi|kha|chac|nhanh|hieu|tap\s+trung|chu\s+dong|tien\s+bo|can\s+than|on\s+dinh|kha\s+on|tam\s+on|dung|hang\s+hai|tich\s+cuc|lam\s+duoc|lam\s+het|vung|nam|cham\s+chi|ngoan|sang\s+tao|tu\s+tin|nho\s+bai|ro\s+rang|day\s+du|hoan\s+thanh|xuat\s+sac)(\s|$)/';
        if (preg_match($strengthPattern, $folded)) {
            return ['bucket' => 'strengths', 'text' => self::restoreUnaccentedSnippet($clause, $folded), 'severe' => false];
        }

        return ['bucket' => 'observations', 'text' => $clause, 'severe' => false];
    }

    private static function restoreUnaccentedSnippet(string $raw, string $folded): string
    {
        // Only apply light phrase restoration if teacher typed pure ASCII (no Vietnamese accents)
        if ($raw !== $folded && mb_strtolower($raw) !== $folded) {
            return $raw;
        }
        $replacements = [
            '/\bhay quen dau tru\b/i' => 'hay quên dấu trừ',
            '/\bhay nham dau tru\b/i' => 'hay nhầm dấu trừ',
            '/\bhay quen dau\b/i' => 'hay quên dấu',
            '/\bhay nham dau\b/i' => 'hay nhầm dấu',
            '/\bnham dau\b/i' => 'nhầm dấu',
            '/\bquen dau\b/i' => 'quên dấu',
            '/\btinh nham\b/i' => 'tính nhầm',
            '/\btinh sai\b/i' => 'tính sai',
            '/\bchua thuoc cong thuc\b/i' => 'chưa thuộc công thức',
            '/\bchua vung\b/i' => 'chưa vững',
            '/\bchua hieu\b/i' => 'chưa hiểu kỹ',
            '/\blam cham\b/i' => 'làm bài còn chậm',
            '/\blam tot\b/i' => 'làm tốt',
            '/\bhoc gioi\b/i' => 'học giỏi',
            '/\bhoc tot\b/i' => 'học tốt',
            '/\bhieu nhanh\b/i' => 'hiểu bài nhanh',
            '/\btien bo\b/i' => 'tiến bộ rõ rệt',
            '/\bcham chi\b/i' => 'chăm chỉ',
            '/\bcan luyen them\b/i' => 'cần luyện thêm',
            '/\bcan on lai\b/i' => 'cần ôn lại',
            '/\bcan on them\b/i' => 'cần ôn thêm',
            '/\bluyen them\b/i' => 'luyện thêm',
            '/\bon lai\b/i' => 'ôn lại',
            '/\blam them\b/i' => 'làm thêm',
            '/\bdai so\b/i' => 'đại số',
            '/\bhinh hoc\b/i' => 'hình học',
            '/\bphuong trinh\b/i' => 'phương trình',
            '/\btham so\b/i' => 'tham số',
            '/\bcong thuc\b/i' => 'công thức',
            '/\bbai tap\b/i' => 'bài tập',
            '/\bkien thuc\b/i' => 'kiến thức',
            '/\btrinh bay\b/i' => 'trình bày',
            '/\bcan than\b/i' => 'cẩn thận',
        ];
        return (string)preg_replace(array_keys($replacements), array_values($replacements), $raw);
    }

    private static function foldVi(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        static $map = [
            'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a',
            'ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
            'â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a',
            'đ'=>'d',
            'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e',
            'ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
            'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
            'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o',
            'ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o',
            'ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
            'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u',
            'ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
            'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
        ];
        return strtr($lower, $map);
    }

    private static function joinClauses(array $items, string $mode): string
    {
        $cleaned = [];
        foreach ($items as $item) {
            $s = trim($item, " \t\n\r\0\x0B.,;");
            if ($mode === 'subject' || $mode === 'weakness' || $mode === 'action') {
                $s = (string)preg_replace('/^(em|bé|học viên|bạn ấy|con)\s+/iu', '', $s);
            }
            if ($mode === 'weakness') {
                $s = (string)preg_replace('/^(vẫn\s+còn|còn)\s+/iu', '', $s);
            }
            if ($mode === 'action') {
                $s = (string)preg_replace('/^(cần\s+phải|nên|cần|phải)\s+/iu', '', $s);
            }
            $s = self::lcFirstVi(trim($s));
            if ($s !== '') {
                $cleaned[] = $s;
            }
        }
        $count = count($cleaned);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $cleaned[0];
        }
        $last = array_pop($cleaned);
        return implode(', ', $cleaned) . ' và ' . $last;
    }

    private static function lcFirstVi(string $text): string
    {
        if ($text === '') {
            return '';
        }
        // Preserve uppercase acronyms like BTVN, IELTS, HSG
        if (preg_match('/^[A-ZĐ]{2,}/u', $text)) {
            return $text;
        }
        return mb_strtolower(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private static function formatSentence(string $text): string
    {
        $clean = trim($text, " \t\n\r\0\x0B.");
        return self::lcFirstVi($clean);
    }

    private static function recentHistory(int $classId, int $studentId, string $beforeDate, int $excludeSessionId): array
    {
        try {
            return Store::rows(
                "SELECT b.ngay, s.trang_thai_diem_danh, s.diem_bai_tap_giay, s.muc_tiep_thu
                 FROM so_theo_doi_buoi_hoc s
                 JOIN buoi_hoc b ON b.id = s.buoi_hoc_id
                 WHERE b.lop_id = ? AND s.hoc_vien_id = ? AND b.id <> ? AND b.ngay <= ?
                 ORDER BY b.ngay DESC, b.id DESC
                 LIMIT 3",
                [$classId, $studentId, $excludeSessionId, $beforeDate]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    private static function summarizeHistory(array $history, ?float $currentScore): array
    {
        $prevScore = null;
        $recentAbsences = 0;
        foreach ($history as $row) {
            if (in_array($row['trang_thai_diem_danh'] ?? '', ['vang_co_phep', 'vang_khong_phep'], true)) {
                $recentAbsences++;
            }
            if ($prevScore === null && isset($row['diem_bai_tap_giay']) && $row['diem_bai_tap_giay'] !== null && $row['diem_bai_tap_giay'] !== '') {
                $prevScore = (float)$row['diem_bai_tap_giay'];
            }
        }
        $delta = ($currentScore !== null && $prevScore !== null)
            ? round($currentScore - $prevScore, 2)
            : null;

        return [
            'prevScore' => $prevScore,
            'scoreDelta' => $delta,
            'recentAbsences' => $recentAbsences,
        ];
    }

    private static function friendlyStudentName(string $fullName): string
    {
        $clean = trim((string)preg_replace('/\s*\[[^\]]*\]\s*/u', ' ', $fullName));
        $clean = trim((string)preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '') {
            return 'học viên';
        }
        $parts = explode(' ', $clean);
        if (count($parts) >= 2) {
            return implode(' ', array_slice($parts, -2));
        }
        return $parts[0];
    }

    private static function fmtScore(float $value): string
    {
        $rounded = round($value, 2);
        return fmod($rounded, 1.0) === 0.0
            ? (string)(int)$rounded
            : rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
    }

    private static function resolveApiKey(): string
    {
        $key = trim((string)(getenv('GEMINI_API_KEY') ?: ''));
        if ($key === '') {
            $key = trim((string)(getenv('GOOGLE_API_KEY') ?: ''));
        }
        return $key;
    }

    private static function resolveModel(): string
    {
        $configured = trim((string)(getenv('GEMINI_MODEL') ?: ''));
        if ($configured === '' || preg_match('/^gemini-(1\.5|2\.0|2\.5)-/i', $configured)) {
            return self::DEFAULT_MODEL;
        }
        return $configured;
    }

    private static function cleanString(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $clean = trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value));
        if ($clean === '') {
            return null;
        }
        if (mb_strlen($clean) > $max) {
            $clean = rtrim(mb_substr($clean, 0, $max - 1)) . '…';
        }
        return $clean;
    }
}
