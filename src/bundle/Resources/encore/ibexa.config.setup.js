const path = require('path');

// The tree component of the three trees (content tree, menu tree, tree of the field). A package installed by a link (while it is developed)
// has its sources outside of the project, where webpack and TypeScript do not look for what they import: the aliases point at the project's
// own modules, at their `dist` folder (the script, and the types next to it). Ibexa writes the aliases in the `tsconfig.json` too
// (`yarn ibexa-generate-tsconfig`).
module.exports = (Encore) => {
    const modules = path.resolve(process.cwd(), 'node_modules/@headless-tree');

    Encore.addAliases({
        '@headless-tree/core': path.join(modules, 'core/dist'),
        '@headless-tree/react': path.join(modules, 'react/dist'),
    });
};
