<?php partial('page_header', ['title' => 'Engagement', 'subtitle' => 'Run employee surveys, measure eNPS, recognise colleagues, and collect ideas']); ?>

<div class="row g-4 mb-4">
    <?php if ($manage): ?>
    <div class="col-xl-4">
        <section class="panel h-100">
            <h2 class="h5">Create survey or poll</h2>
            <form method="post" action="<?= url('engagement/surveys') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="survey-title">Title</label><input class="form-control" id="survey-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="survey-type">Type</label><select class="form-select" id="survey-type" name="survey_type"><option value="enps">Employee NPS</option><option value="poll">Poll</option><option value="survey">Open survey</option></select></div>
                <div><label class="form-label" for="survey-question">Question</label><textarea class="form-control" id="survey-question" name="question" maxlength="5000" required></textarea></div>
                <div><label class="form-label" for="survey-options">Poll options <span class="text-secondary">(if applicable)</span></label><input class="form-control" id="survey-options" name="options_text" placeholder="Remote, Hybrid, Office"><div class="form-text">Separate options with commas.</div></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="survey-opens">Opens <span class="text-secondary">(optional)</span></label><input class="form-control" id="survey-opens" type="datetime-local" name="opens_at"></div><div class="col"><label class="form-label" for="survey-closes">Closes <span class="text-secondary">(optional)</span></label><input class="form-control" id="survey-closes" type="datetime-local" name="closes_at"></div></div>
                <div><label class="form-label" for="survey-status">Initial status</label><select class="form-select" id="survey-status" name="status"><option value="open">Open</option><option value="draft">Draft</option></select></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="survey-anonymous" name="anonymous" value="1" checked><label class="form-check-label" for="survey-anonymous">Keep individual responses anonymous in reporting</label></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create survey</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>">
        <section class="panel h-100">
            <h2 class="h5">Surveys and results</h2>
            <?php if (!$surveys): ?>
                <?php partial('empty_state', ['icon' => 'bi-chat-square-text', 'title' => 'No active surveys', 'message' => $manage ? 'Create a survey, poll, or employee NPS question.' : 'Open surveys will appear here.']); ?>
            <?php else: ?>
                <div class="vstack gap-3">
                    <?php foreach ($surveys as $survey): ?>
                        <article class="border rounded p-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                <div><h3 class="h6 mb-1"><?= e($survey['title']) ?></h3><p class="mb-0 text-secondary"><?= e($survey['question']) ?></p></div>
                                <div class="text-end"><span class="badge text-bg-light border"><?= e(strtoupper($survey['survey_type'])) ?></span> <span class="badge <?= $survey['status'] === 'open' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(ucfirst($survey['status'])) ?></span></div>
                            </div>
                            <?php if ($manage && $survey['anonymous'] && (int) $survey['response_count'] < 5): ?>
                                <p class="mb-0 small text-secondary">Anonymous results appear after at least five responses.</p>
                            <?php elseif ($manage): ?>
                                <div class="d-flex flex-wrap gap-3 small text-secondary">
                                    <span><strong class="text-body"><?= e($survey['response_count']) ?></strong> responses</span>
                                    <?php if ($survey['survey_type'] === 'enps'): ?><span><strong class="text-body"><?= e($survey['enps_score'] ?? 'No score') ?></strong> eNPS</span><span><strong class="text-body"><?= e($survey['average_score'] ?? 'No score') ?></strong> average</span><?php endif; ?>
                                    <span><?= $survey['anonymous'] ? 'Anonymous reporting' : 'Named participation' ?></span>
                                </div>
                            <?php elseif (isset($responded[$survey['id']])): ?>
                                <p class="mb-0 text-success"><i class="bi bi-check-circle" aria-hidden="true"></i> Response submitted</p>
                            <?php else: ?>
                                <p class="small text-secondary">
                                    <?= $survey['anonymous']
                                        ? 'Your participation is recorded separately to prevent duplicates. Answers omit your name and submission time. HR sees summary results after five responses. Avoid names or identifying details in free text.'
                                        : 'This response is linked to your employee record and submission time. Authorised administrators can identify you.' ?>
                                </p>
                                <form method="post" action="<?= url('engagement/respond') ?>" class="row g-2 align-items-end mt-2">
                                    <?= csrf_field() ?><input type="hidden" name="survey_id" value="<?= e($survey['id']) ?>">
                                    <?php if ($survey['survey_type'] === 'enps'): ?>
                                        <div class="col-md-4"><label class="form-label" for="survey-score-<?= e($survey['id']) ?>">Score from 0 to 10</label><input class="form-control" id="survey-score-<?= e($survey['id']) ?>" type="number" name="score" min="0" max="10" required></div>
                                    <?php elseif ($survey['survey_type'] === 'poll'): ?>
                                        <div class="col-md-5"><label class="form-label" for="survey-option-<?= e($survey['id']) ?>">Your choice</label><select class="form-select" id="survey-option-<?= e($survey['id']) ?>" name="option_value" required><?php foreach (array_filter(array_map('trim', explode(',', (string) $survey['options_text']))) as $option): ?><option value="<?= e($option) ?>"><?= e($option) ?></option><?php endforeach; ?></select></div>
                                    <?php endif; ?>
                                    <div class="col"><label class="form-label" for="survey-comment-<?= e($survey['id']) ?>"><?= $survey['survey_type'] === 'survey' ? 'Response' : 'Comment (optional)' ?></label><input class="form-control" id="survey-comment-<?= e($survey['id']) ?>" name="comment" maxlength="5000" <?= $survey['survey_type'] === 'survey' ? 'required' : '' ?>></div>
                                    <div class="col-md-auto"><button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Submit</button></div>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h2 class="h5">Share recognition or an idea</h2>
            <form method="post" action="<?= url('engagement/posts') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="engagement-type">Type</label><select class="form-select" id="engagement-type" name="post_type"><option value="recognition">Recognition</option><option value="idea">Idea</option></select></div>
                <div><label class="form-label" for="engagement-title">Title</label><input class="form-control" id="engagement-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="engagement-body">Message</label><textarea class="form-control" id="engagement-body" name="body" maxlength="5000" rows="4" required></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Share</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <h2 class="h5">Recognition and ideas</h2>
            <?php if (!$posts): ?>
                <?php partial('empty_state', ['icon' => 'bi-chat-square-heart', 'title' => 'No engagement posts', 'message' => 'Recognition and employee ideas will appear here.']); ?>
            <?php else: ?>
                <div class="vstack gap-3">
                    <?php foreach ($posts as $post): ?>
                        <article class="border-bottom pb-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2"><h3 class="h6 mb-1"><?= e($post['title']) ?></h3><span class="badge text-bg-light border"><?= e(ucfirst($post['post_type'])) ?> · <?= e(ucwords(str_replace('_', ' ', $post['status']))) ?></span></div>
                            <p class="mb-1"><?= nl2br(e($post['body'])) ?></p>
                            <p class="small text-secondary mb-0">Shared by <?= e($post['legal_name']) ?> on <?= e($post['created_at']) ?></p>
                            <?php if ($manage): ?>
                                <form method="post" action="<?= url('engagement/posts/status') ?>" class="d-flex gap-2 mt-2">
                                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($post['id']) ?>">
                                    <label class="visually-hidden" for="post-status-<?= e($post['id']) ?>">Status for <?= e($post['title']) ?></label>
                                    <select class="form-select form-select-sm w-auto" id="post-status-<?= e($post['id']) ?>" name="status"><option value="published" <?= $post['status'] === 'published' ? 'selected' : '' ?>>Published</option><option value="under_review" <?= $post['status'] === 'under_review' ? 'selected' : '' ?>>Under review</option><option value="implemented" <?= $post['status'] === 'implemented' ? 'selected' : '' ?>>Implemented</option><option value="archived">Archive</option></select>
                                    <button class="btn btn-sm btn-outline-primary">Save</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
