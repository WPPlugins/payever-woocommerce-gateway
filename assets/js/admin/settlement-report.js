jQuery(document).ready(function ($) {
    // Date pickers
    $('#date-from').datepicker({ dateFormat: 'yy-mm-dd' });
    $('#date-to').datepicker({ dateFormat: 'yy-mm-dd' });

    // Init jqGrid
    jQuery.jgrid.defaults.width = jQuery('#wpbody-content').width() - 20;
    $('#jqGrid').jqGrid({
        url          : Payever_Settlement_Report.grid_data_url,
        datatype     : 'json',
        colModel     : [
            {
                label    : Payever_Settlement_Report.transactionId,
                name     : 'transaction_id',
                key      : true,
                sorttype: 'text'
            },
            {
                label   : Payever_Settlement_Report.orderId,
                name    : 'order_id',
                sorttype: 'text'
            },
            {
                label   : Payever_Settlement_Report.amount,
                name    : 'net_amount',
            },
            {
                label   : Payever_Settlement_Report.currency,
                name    : 'currency',
            },

            {
                label   : Payever_Settlement_Report.customerEmail,
                name    : 'customer_email',
            },
            {
                label   : Payever_Settlement_Report.customerName,
                name    : 'customer_name',
            },
            {
                label   : Payever_Settlement_Report.paymentMethod,
                name    : 'payment_method',
            },
            {
                label   : Payever_Settlement_Report.operationType,
                name    : 'operation_type',
            },
            {
                label   : Payever_Settlement_Report.settlementStatus,
                name    : 'settlement_status',
            },
            {
                label   : Payever_Settlement_Report.initiationDate,
                name    : 'initiation_date',
            },
            {
                label   : Payever_Settlement_Report.executionDate,
                name    : 'execution_date',
            },

        ],
        sortname     : 'transaction_id',
        sortorder    : 'desc',
        loadonce     : false,
        viewrecords  : true,
        height       : 500,
        rowNum       : 20,
        pager        : '#jqGridPager',
        ondblClickRow: function (id, iRow, iCol) {
            if (!id) {
                return false;
            }

            const row = $('#jqGrid').jqGrid('getRowData', id);
            const from = $('#date-from').val(),
                to = $('#date-to').val(),
                payment_method = $('#payment_method').val();

            $.ajax( {
                type: 'GET',
                url: Payever_Settlement_Report.retrieve_url,
                data: {
                    format: 'pdf',
                    reference: row.order_id,
                    'date-from': from,
                    'date-to': to,
                    payment_method: payment_method
                },
                dataType: 'json'
            } ).always( function() {
                //
            } ).done( function ( response ) {
                const binaryString = window.atob(response.data.content);
                const bytes = new Uint8Array(binaryString.length);

                for (let i = 0; i < binaryString.length; i += 1) {
                    bytes[i] = binaryString.charCodeAt(i);
                }

                const blob = new Blob([bytes], {
                    type: 'application/pdf',
                });

                saveFile(blob, response.data.report_id + '.pdf');
            } );
        }
    });

    // Generate report button handler
    $('#generate-report').on('click', function () {
        const from = $('#date-from').val(),
            to = $('#date-to').val(),
            operations = $('#operations').val(),
            payment_method = $('#payment_method').val();

        const actionUrl = Payever_Settlement_Report.grid_data_url;
        const urlObj = new URL(actionUrl);

        // Add parameters
        urlObj.searchParams.set('date-from', from);
        urlObj.searchParams.set('date-to', to);
        urlObj.searchParams.set('operations', operations);
        urlObj.searchParams.set('payment_method', payment_method);

        // Update the action url and refresh the grid
        $('#jqGrid').jqGrid(
            'setGridParam',
            {
                url: urlObj.toString()
            }
        ).trigger('reloadGrid');
    });


    $('button.export').on('click', function (e) {
        const page = $('#jqGrid').getGridParam('page');
        const limit = $('#jqGrid').getGridParam('rowNum');
        const from = $('#date-from').val(),
            to = $('#date-to').val(),
            operations = $('#operations').val(),
            payment_method = $('#payment_method').val();

        const btn = $(e.target);
        let format;
        if (btn.hasClass('pdf')) {
            format = 'pdf';
        } else if (btn.hasClass('csv')) {
            format = 'csv';
        } else if (btn.hasClass('xlsx')) {
            format = 'xlsx';
        }

        btn.prop('disabled', true);
        $.ajax( {
            type: 'GET',
            url: Payever_Settlement_Report.export_url,
            data: {
                format: format,
                page: page,
                limit: limit,
                'date-from': from,
                'date-to': to,
                operations: operations,
                payment_method: payment_method
            },
            dataType: 'json'
        } ).always( function() {
            btn.prop('disabled', false);
        } ).done( function ( response ) {
            const binaryString = window.atob(response.data.content);
            const bytes = new Uint8Array(binaryString.length);

            for (let i = 0; i < binaryString.length; i += 1) {
                bytes[i] = binaryString.charCodeAt(i);
            }

            const EXPORT_MIME_TYPES = {
                pdf: 'application/pdf',
                csv: 'text/csv;charset=utf-8',
                xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            };
            const blob = new Blob([bytes], {
                type: EXPORT_MIME_TYPES[response.data.format] || 'application/octet-stream',
            });

            saveFile(blob, `${response.data.report_id}.${response.data.format}`.toLowerCase());
        } );
    });

    /**
     * Saves a file by creating a downloadable link for the provided data blob and filename.
     *
     * @param {Blob} blob - The blob object containing the file data to be saved.
     * @param {string} filename - The name to assign to the saved file.
     * @return {void} Does not return a value.
     */
    function saveFile(blob, filename) {
        // Fallback if the File System Access API is not supported…
        // Create the blob URL.
        const blobURL = URL.createObjectURL(blob);
        // Create the `<a download>` element and append it invisibly.
        const a = document.createElement('a');
        a.href = blobURL;
        a.download = filename.toLowerCase();
        a.style.display = 'none';
        document.body.append(a);
        // Programmatically click the element.
        a.click();
        setTimeout(function() {
            a.remove();
        });
    }
});
