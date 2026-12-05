<?php
/** @var bool $autoOn */
/** @var int $sendDay */
/** @var string $sendTime */
/** @var object $kpis */
/** @var bool $canToggle */
/** @var bool $canManageRecipients */
/** @var array $recipientUsers */
/** @var array $candidateUsers */
/** @var array $selectedRecipientLookup */
$recipientCount = count($recipientUsers);
$usingCustom = gasVoucherWeeklyParseRecipientIds($settings->recipient_user_ids ?? null) !== null;
?>
<div class="card mb-4">
    <div class="card-body py-3">
        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="do" value="save_schedule">
            <div class="d-flex flex-wrap justify-content-between gap-3 align-items-end">
                <div>
                    <div class="fw-semibold">Email schedule</div>
                    <div class="small text-muted">Auto-email is <?= $autoOn ? 'on' : 'off' ?> every <?= e(gasVoucherWeekdayNames()[$sendDay]) ?> at <?= e(gasVoucherWeeklySendTimeLabel($sendTime)) ?> (Asia/Manila) for the current week. Unused backlog: <?= (int) $kpis->unused_backlog ?>.</div>
                    <div class="small text-muted">The existing LOKA cron queues it on the next run at or after this time. It is not sent twice for the same week.</div>
                    <div class="small text-muted mt-1">
                        Recipients (<?= (int) $recipientCount ?>):
                        <?php if ($recipientCount === 0): ?>
                            none selected<?= $usingCustom ? '' : ' (default role list is empty)' ?>.
                        <?php else: ?>
                            <?php
                            $names = array_map(static fn ($u) => $u->name, $recipientUsers);
                            echo e(implode(', ', array_slice($names, 0, 8)));
                            if ($recipientCount > 8) {
                                echo e(' +' . ($recipientCount - 8) . ' more');
                            }
                            ?>.
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($canToggle): ?>
                <div class="d-flex flex-wrap gap-2 align-items-end">
                    <div>
                        <label class="form-label small mb-1">Send day</label>
                        <select name="send_weekday" class="form-select form-select-sm">
                            <?php foreach (gasVoucherWeekdayNames() as $i => $name): ?>
                            <option value="<?= (int) $i ?>" <?= $sendDay === (int) $i ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small mb-1">Send time</label>
                        <input type="time" name="send_time" class="form-control form-control-sm" value="<?= e($sendTime) ?>" required>
                    </div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="auto_weekly" value="1" id="autoWeekly" <?= $autoOn ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="autoWeekly">Auto-email</label>
                    </div>
                    <button class="btn btn-outline-secondary btn-sm" type="submit">Save</button>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($canManageRecipients && $canToggle): ?>
            <input type="hidden" name="recipients_posted" value="1">
            <hr class="my-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <div class="fw-semibold">Weekly report recipients</div>
                    <div class="small text-muted">All Father / admin only. Auto-email and Send this period use this list. Leave empty to send to no one.</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="recipientSelectAll">Select all</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="recipientClear">Clear</button>
                </div>
            </div>
            <input type="search" id="recipientFilter" class="form-control form-control-sm mb-2" placeholder="Search name, email, or role">
            <div class="border rounded" style="max-height: 280px; overflow-y: auto;">
                <?php if ($candidateUsers === []): ?>
                <p class="small text-muted p-3 mb-0">No active users with an email address.</p>
                <?php else: ?>
                <ul class="list-unstyled mb-0" id="recipientList">
                    <?php foreach ($candidateUsers as $user): ?>
                    <?php
                    $roleLabel = ROLE_LABELS[$user->role]['label'] ?? $user->role;
                    $search = mb_strtolower($user->name . ' ' . $user->email . ' ' . $roleLabel);
                    $checked = isset($selectedRecipientLookup[(int) $user->id]);
                    ?>
                    <li class="recipient-row px-3 py-2 border-bottom" data-search="<?= e($search) ?>">
                        <label class="d-flex align-items-start gap-2 mb-0">
                            <input class="form-check-input mt-1 recipient-box" type="checkbox" name="recipient_ids[]"
                                   value="<?= (int) $user->id ?>" <?= $checked ? 'checked' : '' ?>>
                            <span>
                                <span class="fw-semibold"><?= e($user->name) ?></span>
                                <span class="d-block small text-muted"><?= e($user->email) ?> · <?= e($roleLabel) ?></span>
                            </span>
                        </label>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>
<?php if ($canManageRecipients && $canToggle): ?>
<script>
(function () {
    const filter = document.getElementById('recipientFilter');
    const rows = document.querySelectorAll('#recipientList .recipient-row');
    const boxes = () => document.querySelectorAll('#recipientList .recipient-box');
    if (filter) {
        filter.addEventListener('input', function () {
            const q = (filter.value || '').toLowerCase().trim();
            rows.forEach(function (row) {
                const hay = row.getAttribute('data-search') || '';
                row.classList.toggle('d-none', q !== '' && hay.indexOf(q) === -1);
            });
        });
    }
    const allBtn = document.getElementById('recipientSelectAll');
    const clearBtn = document.getElementById('recipientClear');
    if (allBtn) allBtn.addEventListener('click', function () { boxes().forEach(function (b) { b.checked = true; }); });
    if (clearBtn) clearBtn.addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); });
})();
</script>
<?php endif; ?>
