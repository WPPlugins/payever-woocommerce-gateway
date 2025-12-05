wp.plugins.registerPlugin('payever-widget-cart-block', {
    scope: 'woocommerce-checkout',
    render: () => wp.element.createElement(
        wc.blocksCheckout.ExperimentalOrderMeta,
        { name: 'PayeverWidgetCartSlot' },
        wp.element.createElement('div', { dangerouslySetInnerHTML: { __html: payever_widget_data.html } })
    ),
});
