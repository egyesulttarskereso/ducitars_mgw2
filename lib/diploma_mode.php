<?php
/**
 * Diplomás mód ki- és bekapcsolása. A members_datas.diploma_mode íródik,
 * a masteren. Bekapcsolni csak pay_diploma_mode = yes mellett lehet.
 * Kikapcsolni akkor is lehet, ha a jogosultság már nincs meg.
 * A session md_diploma_mode mezője az írás után követi az új értéket.
 */

function diploma_mode_fail(string $message): never
{
    app_log('diploma_mode', $message);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function diploma_mode_error(string $message, int $status): never
{
    json_response(array('success' => false, 'error' => $message), $status);
}

function diploma_mode_select_sql(): string
{
    return 'SELECT pay_diploma_mode, diploma_mode FROM members_datas WHERE id = ? LIMIT 1';
}

function diploma_mode_update_sql(): string
{
    return 'UPDATE members_datas SET diploma_mode = ? WHERE id = ?';
}

/**
 * A kérés csak a yes és a no literál. Más szöveg, üres mező és rossz
 * kis-nagybetű null.
 */
function diploma_mode_parse(string $raw): ?string
{
    if ($raw === 'yes' || $raw === 'no') {
        return $raw;
    }
    return null;
}

/**
 * Bekapcsolás csak fizetett csomagnál. Kikapcsolás mindig mehet.
 *
 * @return array{ok: true, mode: string}|array{ok: false, error: string, status: int}
 */
function diploma_mode_decide(string $payDiplomaMode, string $requested): array
{
    if ($requested !== 'yes' && $requested !== 'no') {
        return array('ok' => false, 'error' => 'Érvénytelen diplomás mód', 'status' => 400);
    }
    if ($requested === 'yes' && $payDiplomaMode !== 'yes') {
        return array('ok' => false, 'error' => 'A diplomás módhoz előfizetés kell', 'status' => 403);
    }
    return array('ok' => true, 'mode' => $requested);
}

/**
 * @return array{success: true, diploma_mode: bool, pay_diploma_mode: bool}
 */
function diploma_mode_payload(string $mode, string $payDiplomaMode): array
{
    return array(
        'success' => true,
        'diploma_mode' => $mode === 'yes',
        'pay_diploma_mode' => $payDiplomaMode === 'yes',
    );
}

function diploma_mode_remember(string $mode): void
{
    if (!isset($_SESSION['sess_member_all_data']) || !is_array($_SESSION['sess_member_all_data'])) {
        return;
    }
    $_SESSION['sess_member_all_data']['md_diploma_mode'] = $mode;
}

/**
 * @return array<string, mixed>|null
 */
function diploma_mode_row(int $memberId): ?array
{
    $db = db();
    $stmt = $db->prepare(diploma_mode_select_sql());
    if ($stmt === false) {
        diploma_mode_fail('select prepare errno=' . $db->errno . ' member=' . $memberId);
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        diploma_mode_fail('select exec errno=' . $errno . ' member=' . $memberId);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        diploma_mode_fail('select result errno=' . $errno . ' member=' . $memberId);
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return $row;
}

function diploma_mode_write(int $memberId, string $mode): void
{
    $db = db();
    $stmt = $db->prepare(diploma_mode_update_sql());
    if ($stmt === false) {
        diploma_mode_fail('update prepare errno=' . $db->errno . ' member=' . $memberId);
    }
    $stmt->bind_param('si', $mode, $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        diploma_mode_fail('update exec errno=' . $errno . ' member=' . $memberId);
    }
    $stmt->close();
}

function diploma_mode_save(int $memberId, string $raw): void
{
    if ($memberId < 1) {
        diploma_mode_fail('member id');
    }
    $requested = diploma_mode_parse($raw);
    if ($requested === null) {
        diploma_mode_error('Érvénytelen diplomás mód', 400);
    }
    $row = diploma_mode_row($memberId);
    if ($row === null) {
        diploma_mode_fail('member datas missing member=' . $memberId);
    }
    $pay = (string) ($row['pay_diploma_mode'] ?? '');
    $decision = diploma_mode_decide($pay, $requested);
    if ($decision['ok'] !== true) {
        diploma_mode_error($decision['error'], $decision['status']);
    }
    $mode = $decision['mode'];
    if ((string) ($row['diploma_mode'] ?? '') !== $mode) {
        diploma_mode_write($memberId, $mode);
    }
    diploma_mode_remember($mode);
    json_response(diploma_mode_payload($mode, $pay));
}
