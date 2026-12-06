<?php
$display = static fn($value): string => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (is_bool($value) ? ($value ? 'Yes' : 'No') : (string) ($value ?? ''));
$label = static fn(string $key): string => ucfirst(str_replace('_', ' ', $key));
$columns = array_values(array_filter(['id', ...array_keys($fields)], static fn($key) => !\Corevia\Http\ResourceSerializer::sensitive($key)));
$delete = function ($id) use ($base, $csrf, $e): void {
    ?>
<form
    method="post"
    action="<?= $e($base . '/' . $id) ?>"
    data-confirm="Delete this record? This action cannot be undone."
>
    <input type="hidden" name="_token" value="<?= $e($csrf) ?>" />
    <input type="hidden" name="_method" value="DELETE" />
    <button type="submit" class="danger">Delete record</button>
</form>
<?php
};
?>
<?php if ($resource_page === 'index'): ?>
<section class="panel">
    <div class="panel-heading">
        <h2><?= $e($entry['label']) ?></h2>
        <?php if ($allowed['create']): ?>
        <a class="button-link" href="<?= $e($base) ?>/create">Create record</a>
        <?php endif; ?>
    </div>
    <form class="toolbar" method="get" action="<?= $e($base) ?>">
        <label>
            <span>Search <?= $e($entry['label']) ?></span>
            <input type="search" name="q" maxlength="200" value="<?= $e($query['q'] ?? '') ?>" />
        </label>
        <input type="hidden" name="per_page" value="<?= $e($page['per_page']) ?>" />
        <button type="submit">Search</button>
        <a href="<?= $e($base) ?>">Clear search</a>
    </form>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <?php foreach ($columns as $key): ?>
                    <th scope="col"><?= $e($label($key)) ?></th>
                    <?php endforeach; ?>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($page['data'] === []): ?>
                <tr>
                    <td colspan="<?= $e(count($columns) + 1) ?>" class="empty-state">
                        No records match your search.
                    </td>
                </tr>
                <?php endif; ?>
                <?php foreach ($page['data'] as $record): ?>
                <tr>
                    <?php foreach ($columns as $key): ?>
                    <td><?= $e($display($record[$key] ?? null)) ?></td>
                    <?php endforeach; ?>
                    <td>
                        <div class="row-actions">
                            <a href="<?= $e($base . '/' . $record['id']) ?>">View</a>
                            <?php if ($allowed['update']): ?>
                            <a href="<?= $e($base . '/' . $record['id'] . '/edit') ?>">Edit</a>
                            <?php endif; ?>
                            <?php if ($allowed['delete']):
                                $delete($record['id']);
                            endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <nav aria-label="Pagination">
        <p>
            Page <?= $e($page['page']) ?> of <?= $e($page['last_page']) ?>; <?= $e($page['total']) ?>
            records
        </p>
        <?php foreach ([-1 => 'Previous', 1 => 'Next'] as $delta => $text):
            $next = $page['page'] + $delta; ?>
        <?php if ($next < 1 || $next > $page['last_page']): ?>
        <span class="page-disabled" aria-disabled="true"><?= $e($text) ?></span>
        <?php else: ?>
        <a rel="<?= $delta === 1 ? 'next' : 'prev' ?>" href="<?= $e(
            $base .
                '?' .
                http_build_query([
                    'q' => $query['q'] ?? '',
                    'per_page' => $page['per_page'],
                    'page' => $next
                ])
        ) ?>">
            <?= $e($text) ?>
        </a>
        <?php endif; ?>
        <?php
        endforeach; ?>
    </nav>
</section>
<?php elseif ($resource_page === 'show'): ?>
<section class="panel">
    <div class="panel-heading">
        <h2>Record <?= $e($record_id) ?></h2>
        <div class="row-actions">
            <?php if ($allowed['update']): ?>
            <a href="<?= $e($base . '/' . $record_id . '/edit') ?>">Edit</a>
            <?php endif; ?>
            <?php if ($allowed['delete']):
                $delete($record_id);
            endif; ?>
        </div>
    </div>
    <dl class="record-details">
        <?php foreach ($columns as $key): ?>
        <dt><?= $e($label($key)) ?></dt>
        <dd><?= $e($display($row[$key] ?? null)) ?></dd>
        <?php endforeach; ?>
    </dl>
    <a href="<?= $e($base) ?>">Back to records</a>
</section>
<?php elseif ($resource_page === 'error'): ?>
<section class="panel">
    <p role="alert"><?= $e($message ?? 'This request is unavailable.') ?></p>
    <?php if ($errors): ?>
    <ul>
        <?php foreach ($errors as $key => $messages):
            foreach ($messages as $code): ?>
        <li data-error-code="<?= $e($code) ?>"><?= $e($label($key) . ': ' . ucfirst(str_replace('_', ' ', $code))) ?></li>
        <?php endforeach;
        endforeach; ?>
    </ul>
    <?php endif; ?>
    <a href="<?= $e($base) ?>">Back to records</a>
</section>
<?php else: ?>
<section class="panel">
    <div class="panel-heading">
        <h2><?= $record_id === null ? 'Create' : 'Edit' ?> record</h2>
        <a href="<?= $e($allowed['view'] ? $base : '/admin') ?>"><?= $allowed['view'] ? 'Back to records' : 'Back to workspace' ?></a>
    </div>
    <?php if ($errors): ?>
    <div role="alert">
        <strong>Please check your information</strong>
        <ul>
            <?php foreach ($errors as $key => $messages):
                foreach ($messages as $code): ?>
            <li data-error-code="<?= $e($code) ?>">
                <?= $e($label($key)) ?>: <?= $e(
                    match ($code) {
                        'required' => 'This field is required.',
                        'unknown' => 'This field cannot be changed.',
                        'server_controlled' => 'This field is controlled by the server.',
                        default => ucfirst(str_replace('_', ' ', $code)) . '.'
                    }
                ) ?>
            </li>
            <?php endforeach;
            endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <form method="post" action="<?= $e($base . ($record_id === null ? '' : '/' . $record_id)) ?>">
        <input type="hidden" name="_token" value="<?= $e($csrf) ?>" />
        <?php if ($record_id !== null): ?>
        <input type="hidden" name="_method" value="PUT" />
        <?php endif; ?>
        <div class="form-grid">
            <?php foreach ($fields as $key => $field):

                if (in_array($key, ['owner_id', 'tenant_id'], true)) {
                    continue;
                }
                $type = $field['type'];
                $sensitive = \Corevia\Http\ResourceSerializer::sensitive($key);
                $value = $sensitive ? '' : $display($row[$key] ?? '');
                $invalid = isset($errors[$key]);
                ?>
            <label for="resource-<?= $e($key) ?>">
                <span><?= $e($label($key)) ?></span>
                <?php if (in_array($type, ['boolean', 'bool'], true)): ?>
                <input type="hidden" name="<?= $e($key) ?>" value="0" />
                <input
                    id="resource-<?= $e($key) ?>"
                    type="checkbox"
                    name="<?= $e($key) ?>"
                    value="1"
                    <?= !empty($row[$key]) ? 'checked' : '' ?>
                    aria-invalid="<?= $invalid ? 'true' : 'false' ?>"
                />
                <?php elseif ($type === 'json' && !$sensitive): ?>
                <textarea id="resource-<?= $e($key) ?>" name="<?= $e($key) ?>" aria-invalid="<?= $invalid?'true':'false' ?>" <?= ($field['nullable']??false)?'':'required' ?>><?= $e($value) ?></textarea>
                <?php else:$inputType = $sensitive
                        ? 'password'
                        : match ($type) {
                            'email' => 'email',
                            'date' => 'date',
                            'integer', 'number' => 'number',
                            default => 'text'
                        }; ?>
                <input
                    id="resource-<?= $e($key) ?>"
                    type="<?= $e($inputType) ?>"
                    name="<?= $e($key) ?>"
                    value="<?= $e($value) ?>"
                    <?= $type === 'number' ? 'step="any"' : '' ?>
                    <?= $sensitive ? 'autocomplete="new-password"' : '' ?>
                    aria-invalid="<?= $invalid ? 'true' : 'false' ?>"
                    <?= $field['nullable'] ?? false ? '' : 'required' ?>
                />
                <?php endif; ?>
            </label>
            <?php
            endforeach; ?>
        </div>
        <div class="row-actions">
            <button type="submit">Save record</button>
            <a class="button-link" href="<?= $e($allowed['view'] ? $base : '/admin') ?>">Cancel</a>
        </div>
    </form>
</section>
<?php endif; ?>
