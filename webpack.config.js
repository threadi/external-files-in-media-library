const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
  ...defaultConfig,
  performance: {
    ...defaultConfig.performance,
    // DataViews is part of our scripts, as WordPress does not provide it as own script.
    maxAssetSize: 300 * 1024,
    maxEntrypointSize: 450 * 1024,
  },
};
