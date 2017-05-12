(function( $ ) {
    "use strict";

    $('body').on('change', 'input[name="payment_method"]', function() { $('body').trigger('update_checkout'); });

    if (window.addEventListener) {
        window.addEventListener("message", onMessagePayever, false);
    } else if (window.attachEvent) {
        window.attachEvent("onmessage", onMessagePayever, false);
    }

    function onMessagePayever(event)
    {
        if (event.data && event.data.event == "payeverCheckoutHeightChanged") {
            var value = Math.max(0, parseInt(event.data.value));
            $('#payever_iframe').height(value);
        }
    }
})(jQuery);