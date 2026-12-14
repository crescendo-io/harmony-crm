/* eslint-disable import/order */
const CssMinimizerPlugin = require('css-minimizer-webpack-plugin');
const TerserPlugin = require('terser-webpack-plugin');
const webpackBase = require('./webpack.base.js');

webpackBase.mode = 'production';
webpackBase.devtool = false;
webpackBase.optimization = {
    minimize: true,
    minimizer: [
        new CssMinimizerPlugin(),
        new TerserPlugin(
            {
                // test: /\.js(\?.*)?$/i,
                extractComments: false,
                terserOptions: {
                    format: {
                        comments: false,
                    },
                    compress: {
                        drop_console: true,
                        warnings: false,
                    },
                },
            },
        ),
    ],
};

module.exports = webpackBase;
