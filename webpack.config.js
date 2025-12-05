const defaultConfig = require('@wordpress/scripts/config/webpack.config')
const DependencyExtractionWebpackPlugin = require('@woocommerce/dependency-extraction-webpack-plugin')
const path = require('path')
const fs = require('fs')

module.exports = {
    ...defaultConfig,
    plugins: [
        ...defaultConfig.plugins.filter(
            (plugin) =>
                plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
        ),
        new DependencyExtractionWebpackPlugin()
    ],
    entry: {
        'payever-payment-gateway': path.resolve(
            process.cwd(),
            'client',
            'src',
            'app.jsx'
        )
    },
    output: {
        ...defaultConfig.output,
        chunkFilename: 'payever-payment-gateway-block-[name].js',
        path: path.resolve(process.cwd(), 'dist')
    }
}
