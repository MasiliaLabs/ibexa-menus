const path = require('path');

module.exports = (Encore) => {
    Encore.addEntry('ibexa-admin-ui-masilia-menus-react-js', [
        path.resolve(__dirname, '../public/admin/menus/index.tsx'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-menus-react-css', [
        path.resolve(__dirname, '../public/admin/menus/menus.scss'),
    ]);
};
