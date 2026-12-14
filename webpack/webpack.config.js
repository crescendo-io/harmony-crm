const fs = require('fs');
const path = require('path');

function guessThemeName() {
    const themesDir = path.resolve(__dirname, '../web/wp-content/themes');
    try {
        const entries = fs.readdirSync(themesDir, { withFileTypes: true });
        const dirs = entries.filter((e) => e.isDirectory()).map((e) => e.name);

        if (dirs.length === 1) return dirs[0];
        if (dirs.includes('bouygues-lemag')) return 'bouygues-lemag';
        return dirs[0];
    } catch (e) {
        return undefined;
    }
}

const themeName = process.env.WP_THEME_NAME || guessThemeName();
const domain = process.env.DOMAIN || 'localhost';
const port = process.env.NODE_PORT || '3000';

const config = {
    entry: {
        app: ['./assets/scss/app.scss', './assets/js/app.js'],
    },
    domain,
    proxy: `https://${domain}/`,
    port,
    theme_name: themeName,
    output_filename: 'js/[name].js',
    assets_publicPath: themeName ? `/wp-content/themes/${themeName}/assets/` : '/wp-content/themes/undefined/assets/', // Urls dans le fichier final
    debug: (process.env.NODE_ENV === 'development'),
};

module.exports = config;
