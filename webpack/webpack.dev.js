/* eslint-disable import/order */
const webpackBase = require('./webpack.base');
const config = require('./webpack.config');
const BrowserSyncPlugin = require('browser-sync-webpack-plugin');
const fs = require('fs');

webpackBase.mode = 'development';

const dockerKeyPath = `/etc/certs/${config.domain}.key`;
const dockerCertPath = `/etc/certs/${config.domain}.crt`;
const hasDockerCerts = fs.existsSync(dockerKeyPath) && fs.existsSync(dockerCertPath);

webpackBase.plugins.push(
    hasDockerCerts
        // docker nginx communication
        ? new BrowserSyncPlugin({
            https: {
                key: dockerKeyPath,
                cert: dockerCertPath,
            },
            host: 'nginx', // DO NOT CHANGE ! nginx is the name of the docker container
            proxy: `https://${config.domain}`, // DO NOT CHANGE ! nginx is the name of the docker container
            port: config.port,
            files: ['web/wp-content/themes/**/*.+(html|php|twig)'],
            open: false,
        })
        // desktop / non-docker run
        : new BrowserSyncPlugin({
            proxy: config.proxy,
            port: config.port,
            files: ['web/wp-content/themes/**/*.+(html|php|twig)'],
            open: false,
        }),
);

module.exports = webpackBase;
