/* Gerencia o ciclo de sincronização acionado por clique, realizando chamadas AJAX recursivas até que todos os itens sejam processados. */
jQuery(document).ready(function ($) {
    var syncing = false;
    var $status = $('#wp-minio-sync-status');
    var $progress = $('#wp-minio-sync-progress');

    $('#wp-minio-sync-btn-cycle').click(function () {
        if (syncing) return;
        syncing = true;
        $status.find('p:first').html('<strong>Status:</strong> Iniciando ciclo de sincronização...');
        $progress.html('Carregando...');
        runCycle();
    });

    function runCycle() {
        $.ajax({
            url: WPMinioSync.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'wp_minio_sync_cycle',
                _wpnonce: WPMinioSync.nonce
            },
            success: function (resp) {
                if (resp.success) {
                    var batchDone = resp.data.processedCount;
                    var totalProcessed = parseInt($('#wp-minio-sync-progress').attr('data-total')) || 0;
                    totalProcessed += batchDone;

                    $('#wp-minio-sync-status').find('p:first').html('<strong>Status:</strong> Processando...');
                    $('#wp-minio-sync-progress').html('Total processados neste ciclo: ' + totalProcessed);
                    $('#wp-minio-sync-progress').attr('data-total', totalProcessed);

                    if (resp.data.hasMore) {
                        runCycle();
                    } else {
                        syncing = false;
                        $('#wp-minio-sync-status').find('p:first').html('<strong>Status:</strong> Finalizado!');
                        $('#wp-minio-sync-progress').html('Total processados: ' + totalProcessed);
                    }
                } else {
                    syncing = false;
                    $('#wp-minio-sync-status').find('p:first').html('<strong>Status:</strong> Erro!');
                    $('#wp-minio-sync-progress').html('Detalhes: ' + resp.data.message);
                }
            },
            error: function (xhr, textStatus, errorThrown) {
                syncing = false;
                $('#wp-minio-sync-status').find('p:first').html('<strong>Status:</strong> Erro Ajax!');
                $('#wp-minio-sync-progress').html(textStatus + ': ' + errorThrown);
            }
        });
    }

});

jQuery(document).ready(function($) {
    var downloadingPeriod = false;
    var currentOffset = 0;
    var startDate = '';
    var endDate = '';
    var $downloadPeriodStatus = $('#wp-minio-sync-download-period-status');
    var $downloadPeriodProgress = $('#wp-minio-sync-download-period-progress');

    $('#wp-minio-sync-download-period-btn-cycle').click(function () {
        if (downloadingPeriod) return;

        startDate = $('#wp-minio-sync-start-date-period').val();
        endDate = $('#wp-minio-sync-end-date-period').val();

        if (!startDate || !endDate) {
            alert("Informe as datas corretamente.");
            return;
        }

        downloadingPeriod = true;
        currentOffset = 0;
        $downloadPeriodStatus.find('p:first').html('<strong>Status:</strong> Iniciando ciclo de download por período...');
        $downloadPeriodProgress.html('Carregando...');
        $downloadPeriodProgress.attr('data-total', 0);

        runDownloadPeriodCycle();
    });

    function runDownloadPeriodCycle() {
        $.ajax({
            url: WPMinioSync.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'wp_minio_sync_download_period_cycle',
                _wpnonce: WPMinioSync.nonce,
                start_date: startDate,
                end_date: endDate,
                offset: currentOffset
            },
            success: function (resp) {
                if (resp.success) {
                    var batchDone = resp.data.processedCount;
                    var totalDownloaded = parseInt($downloadPeriodProgress.attr('data-total')) || 0;
                    totalDownloaded += batchDone;
                    $downloadPeriodProgress.attr('data-total', totalDownloaded);

                    $downloadPeriodStatus.find('p:first').html('<strong>Status:</strong> Processando...');
                    $downloadPeriodProgress.html('Total baixados neste ciclo: ' + totalDownloaded);

                    if (resp.data.hasMore) {
                        currentOffset = resp.data.newOffset;
                        runDownloadPeriodCycle();
                    } else {
                        downloadingPeriod = false;
                        $downloadPeriodStatus.find('p:first').html('<strong>Status:</strong> Finalizado!');
                        $downloadPeriodProgress.html('Total baixados: ' + totalDownloaded);
                    }
                } else {
                    downloadingPeriod = false;
                    $downloadPeriodStatus.find('p:first').html('<strong>Status:</strong> Erro!');
                    $downloadPeriodProgress.html('Detalhes: ' + resp.data.message);
                }
            },
            error: function (xhr, textStatus, errorThrown) {
                downloadingPeriod = false;
                $downloadPeriodStatus.find('p:first').html('<strong>Status:</strong> Erro Ajax!');
                $downloadPeriodProgress.html(textStatus + ': ' + errorThrown);
            }
        });
    }
});
