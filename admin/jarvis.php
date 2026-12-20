<?php
// admin/jarvis.php

declare(strict_types=1);

/**
 * Admin: Jarvis. Switch, greeting, birth date, starter questions and personal facts.
 * Shows whether the key is found in .env (never the key itself), what Jarvis currently knows,
 * and lets you send a test message.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();
$self  = 'admin/jarvis.php';

$form   = Jarvis::settings();
$errors = [];
$test   = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save') {
            $validated = Jarvis::validate($_POST);
            if ($validated['errors'] === []) {
                Jarvis::save($validated['fields']);
                Session::flash('notice', 'Jarvis settings saved.');
                Activity::log('jarvis_saved', 'jarvis', null, 'Updated the Jarvis settings');
                Auth::redirect($self);
            }
            $errors = $validated['errors'];
            $form   = $validated['fields'] + $form;
        } elseif ($action === 'test') {
            if (!Jarvis::isConfigured()) {
                Session::flash('error', 'Jarvis is not configured yet. Add the JARVIS_ lines to your .env file first.');
                Auth::redirect($self);
            }
            try {
                $answer = Jarvis::reply([], 'Hello Jarvis, who are you and what can you tell me about the owner?');
                $test   = ['ok' => true, 'reply' => $answer['reply'], 'links' => count($answer['links']), 'suggestions' => $answer['suggestions']];
            } catch (Throwable $e) {
                $test = ['ok' => false, 'error' => $e->getMessage()];
            }
        } else {
            Session::flash('error', 'Unknown action.');
            Auth::redirect($self);
        }
    } catch (Throwable $e) {
        error_log('admin/jarvis: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        Auth::redirect($self);
    }
}

$val  = static fn (string $key): string => (string) ($GLOBALS['form'][$key] ?? '');
$err  = static fn (string $key): string => isset($GLOBALS['errors'][$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($GLOBALS['errors'][$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($GLOBALS['errors'][$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

$ok = static fn (bool $yes): string => $yes
    ? '<span class="chip chip--sm chip--solid"><i class="bi bi-check2" aria-hidden="true"></i> Yes</span>'
    : '<span class="chip chip--sm chip--warn">No</span>';

AdminLayout::begin($admin, 'Jarvis', 'jarvis.php');
AdminLayout::heading('Site', '<em>Jarvis</em>');
?>

<div class="pe-layout">
    <div class="pe-main">
        <form method="post" action="<?= e(url($self)) ?>" class="pe-form">
            <?= Session::csrfField() ?>
            <input type="hidden" name="action" value="save">

            <section class="card-pf pe-card" aria-labelledby="jv-general">
                <h2 id="jv-general" class="pe-card__title">Welcome &amp; <em>switch</em></h2>

                <label class="check-inline"><input type="checkbox" name="enabled" value="1"<?= !empty($form['enabled']) ? ' checked' : '' ?>> Show Jarvis on the website</label>

                <div class="form-field">
                    <label class="field-label" for="jv-greeting">Greeting <span class="field-hint">(shown when someone opens Jarvis; empty = default)</span></label>
                    <textarea class="input-pf" id="jv-greeting" name="greeting" rows="3" maxlength="300"<?= $aria('greeting') ?>><?= e($val('greeting')) ?></textarea>
                    <?= $err('greeting') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="jv-starters">Starter questions <span class="field-hint">(one per line, up to 3, shown as buttons)</span></label>
                    <textarea class="input-pf" id="jv-starters" name="starters" rows="4"<?= $aria('starters') ?>><?= e($val('starters')) ?></textarea>
                    <?= $err('starters') ?>
                </div>
            </section>

            <section class="card-pf pe-card" aria-labelledby="jv-about">
                <h2 id="jv-about" class="pe-card__title">What Jarvis <em>knows about you</em></h2>
                <p class="field-help">Jarvis already reads your skills, experience, education, achievements, projects, contact details and the About text from the website. Add the rest here: only things you are happy for visitors to hear.</p>

                <div class="form-field">
                    <label class="field-label" for="jv-birth">Birth date <span class="field-hint">(Jarvis works out your age from it, so it never goes out of date)</span></label>
                    <input class="input-pf" type="date" id="jv-birth" name="birthdate" value="<?= e($val('birthdate')) ?>"<?= $aria('birthdate') ?>>
                    <?= $err('birthdate') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="jv-facts">Personal facts <span class="field-hint">(one fact per line)</span></label>
                    <textarea class="input-pf" id="jv-facts" name="facts" rows="14" maxlength="3000"<?= $aria('facts') ?>><?= e($val('facts')) ?></textarea>
                    <p class="field-help">Examples: religion, hobbies, favorite things, languages you speak, rates or how you prefer to be contacted, what kind of projects you want. Jarvis will never say anything that is not here or on your website.</p>
                    <?= $err('facts') ?>
                </div>
            </section>

            <div class="pe-savebar">
                <button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save</button>
            </div>
        </form>
    </div>

    <aside class="pe-aside">
        <section class="card-pf pe-card" aria-labelledby="jv-status">
            <h2 id="jv-status" class="pe-card__title">Status</h2>
            <ul class="admin-list">
                <li><span>Key found in .env</span><strong><?= $ok(Jarvis::hasKey()) ?></strong></li>
                <li><span>Address set in .env</span><strong><?= $ok(Jarvis::hasEndpoint()) ?></strong></li>
                <li><span>Model order</span><strong><?= Jarvis::modelLabel() !== '' ? e(Jarvis::modelLabel()) : '—' ?></strong></li>
                <li><span>Switched on</span><strong><?= $ok(Jarvis::isEnabled()) ?></strong></li>
                <li><span>Live on the website</span><strong><?= $ok(Jarvis::isReady()) ?></strong></li>
            </ul>
            <?php if (Jarvis::problem() !== ''): ?>
                <p class="alert-pf" role="status"><strong>Why Jarvis is hidden:</strong> <?= e(Jarvis::problem()) ?></p>
            <?php endif; ?>
        </section>

        <section class="card-pf pe-card" aria-labelledby="jv-test">
            <h2 id="jv-test" class="pe-card__title">Test <em>Jarvis</em></h2>
            <p class="field-help">Sends one real question to the provider (it counts toward your free limits) to check that everything works.</p>
            <form method="post" action="<?= e(url($self)) ?>">
                <?= Session::csrfField() ?>
                <input type="hidden" name="action" value="test">
                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"<?= Jarvis::isConfigured() ? '' : ' disabled' ?>><i class="bi bi-lightning-charge" aria-hidden="true"></i> Send a test question</button>
            </form>

            <?php if ($test !== null && $test['ok']): ?>
                <div class="alert-pf alert-pf--ok" role="status">
                    <strong>It works.</strong>
                    <p class="mb-0"><?= nl2br(e((string) $test['reply']), false) ?></p>
                </div>
            <?php elseif ($test !== null): ?>
                <p class="alert-pf alert-pf--error" role="alert"><strong>It did not work:</strong> <?= e((string) $test['error']) ?></p>
            <?php endif; ?>
        </section>

        <details class="card-pf pe-card">
            <summary class="pe-card__title">What Jarvis sees right now</summary>
            <pre class="jv-know"><?= e(Jarvis::knowledge()) ?></pre>
        </details>
    </aside>
</div>

<?php
AdminLayout::end();