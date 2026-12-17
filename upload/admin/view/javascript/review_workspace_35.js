(function ($) {
    'use strict';
    var endpoint = $('#rw-endpoint');
    var table = $('#rw-products');
    var progress = $('#rw-progress');
    var busy = false, stop = false;

    function lock(active, generating) {
        busy = active;
        $('#rw-run').prop('disabled', active || endpoint.attr('data-enabled') !== '1');
        $('#rw-stop').prop('disabled', !active || !generating);
        $('#rw-check, #rw-send').prop('disabled', active);
    }

    function update(row, result) {
        var locked = result.published || result.stale;
        row.attr('data-version', result.version);
        row.find('.rw-body').val(result.body).prop('disabled', locked);
        row.find('.rw-evidence').text('“' + result.evidence + '”');
        row.find('.rw-pick').prop('checked', false).prop('disabled', result.published || row.attr('data-ready') !== '1');
        row.find('[data-op="edit"],[data-op="publish"]').prop('disabled', locked);
        row.find('[data-op="hide"]').prop('disabled', !result.published);
        row.find('.rw-state').text(result.stale ? 'Description changed · hidden' : result.published ? 'Published' : 'Private draft');
        $('#rw-check').prop('checked', false);
    }

    function submit(row, op, complete) {
        var error = row.find('.rw-error').empty();
        var area = row.find('.rw-body').prop('readonly', true);
        var ok = false;
        $.ajax({
            url: endpoint.attr('data-url'), type: 'POST', dataType: 'json', timeout: 45000,
            data: {
                csrf: endpoint.attr('data-csrf'), product_id: row.attr('data-id'),
                language_id: endpoint.attr('data-language'), version: row.attr('data-version'),
                operation: op, body: area.val(), consent: $('#rw-send').is(':checked') ? 1 : 0,
                verified: op === 'publish' ? 1 : 0
            }
        }).done(function (result) {
            if (result && result.ok) {
                update(row, result);
                ok = true;
            } else {
                error.text(result && result.error || 'Unexpected response.');
            }
        }).fail(function () {
            error.text('Request interrupted. Reload to check the saved state before retrying.');
        }).always(function () {
            area.prop('readonly', false);
            complete(ok);
        });
    }

    $('#rw-check').on('change', function () {
        table.find('.rw-pick:enabled').prop('checked', this.checked);
    });
    table.on('click', '[data-op]', function () {
        if (busy) { progress.text('Wait for the current operation to finish.'); return; }
        var row = $(this).closest('tr');
        var op = $(this).attr('data-op');
        if (op === 'publish' && !window.confirm('Have you checked the facts? Publish this AI-labeled review on all storefronts carrying this product in this language?')) return;
        if (op === 'hide' && !window.confirm('Hide this review on all storefronts?')) return;
        lock(true, false);
        submit(row, op, function () { lock(false, false); });
    });

    $('#rw-stop').on('click', function () { stop = true; });
    $('#rw-run').on('click', function () {
        if (busy) return;
        var selected = table.find('.rw-pick:enabled:checked').closest('tr');
        if (!selected.length) { progress.text('Select at least one product.'); return; }
        if (!$('#rw-send').is(':checked')) { progress.text('Confirm permission to send descriptions first.'); return; }
        if (selected.filter('[data-version!=""]').length && !window.confirm('Replace the selected private drafts, including saved edits?')) return;
        var done = 0, saved = 0, consecutive = 0;
        stop = false;
        lock(true, true);
        function next() {
            if (stop || done === selected.length || consecutive >= 3) {
                lock(false, false);
                progress.text((stop ? 'Stopped. ' : consecutive >= 3 ? 'Stopped after three failures. ' : 'Finished. ') +
                    saved + ' saved, ' + (done - saved) + ' failed, ' + (selected.length - done) + ' remaining.');
                return;
            }
            progress.text('Processing ' + (done + 1) + ' of ' + selected.length + '…');
            submit(selected.eq(done), 'generate', function (ok) {
                done++;
                if (ok) { saved++; consecutive = 0; } else { consecutive++; }
                if (done === selected.length || stop || consecutive >= 3) next();
                else window.setTimeout(next, 3000);
            });
        }
        next();
    });
}(window.jQuery));
