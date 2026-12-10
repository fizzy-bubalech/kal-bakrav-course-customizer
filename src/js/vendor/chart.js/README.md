# Vendored Chart.js

This directory contains the unmodified distribution file `dist/chart.min.js`
from the npm package `chart.js` version `3.9.1` (MIT license, see `LICENSE.md`).

- Package: https://www.npmjs.com/package/chart.js/v/3.9.1
- Tarball: https://registry.npmjs.org/chart.js/-/chart.js-3.9.1.tgz
- Registry SHA-1: `3abf2c775169c4c71217a107163ac708515924b8`
- Registry SHA-512: `sha512-Ro2JbLmvg83gXF5F4sniaQ+lTbSv18E+TIf2cOeiH1Iqd2PGFOtem+DUufMZsCJwFE7ywPOpfXFBwRTGq7dh6w==`

The files below are copied byte-for-byte from the package. SHA-256 checksums
recorded at vendor time:

```
fbc45926e6b46845a0f905552a0e0b1331049bff1115ecf94dbe0904d895e710  chart.min.js
5a0877ad6d818529be4f33009d0942cdf7e2ed7656156f4aba7308459a546030  LICENSE.md
```

Compatibility: the plugin already uses the Chart.js 3.x API (scatter charts and
configuration objects, previously loaded as 3.7.0). Version 3.9.1 is the final
3.x release and keeps that API, so no chart configuration changes are required.

`src/includes/class-astcc-data-visualization.php` loads this local file with a
pinned `3.9.1` version instead of a CDN URL.
