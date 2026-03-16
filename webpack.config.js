/**
 * Webpack configuration – extends @wordpress/scripts defaults.
 * Adds TailwindCSS PostCSS processing and path aliases.
 */

const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path          = require( 'path' );
const MiniCssExtract = require( 'mini-css-extract-plugin' );

module.exports = {
    ...defaultConfig,

    entry: {
        admin:          './assets/src/index.jsx',
        'editor-sidebar': './assets/src/editor-sidebar.jsx',
    },

    output: {
        ...defaultConfig.output,
        path:     path.resolve( __dirname, 'assets/js' ),
        filename: '[name].js',
    },

    resolve: {
        ...defaultConfig.resolve,
        alias: {
            ...( defaultConfig.resolve?.alias || {} ),
            '@': path.resolve( __dirname, 'assets/src' ),
        },
        extensions: [ '.jsx', '.js', '.ts', '.tsx', '.json' ],
    },

    module: {
        ...defaultConfig.module,
        rules: [
            ...( defaultConfig.module?.rules || [] ),
            {
                test: /\.css$/,
                use: [
                    MiniCssExtract.loader,
                    { loader: 'css-loader', options: { importLoaders: 1 } },
                    {
                        loader: 'postcss-loader',
                        options: {
                            postcssOptions: {
                                plugins: [
                                    require( 'tailwindcss' ),
                                    require( 'autoprefixer' ),
                                ],
                            },
                        },
                    },
                ],
            },
        ],
    },

    plugins: [
        ...( defaultConfig.plugins || [] ),
        new MiniCssExtract( {
            filename: '../css/[name].css',
        } ),
    ],

    externals: {
        ...defaultConfig.externals,
        react:     'React',
        'react-dom': 'ReactDOM',
    },
};
