# Geo data (client form: State, City, Postal code)

`states.csv.gz`, `cities.csv.gz`, `postcodes.csv.gz` are compact extracts of the
**Countries States Cities Database** by Darshan Gada (dr5hn), release `v6.4.0-export.1`:
https://github.com/dr5hn/countries-states-cities-database

Licensed under the **Open Database License (ODbL) v1.0** - see `LICENSE.txt`. Postcode data includes
sources with their own terms - see the `NOTICE-*.txt` files. Any public use of the data must keep this
attribution and the licence.

Loaded into `geo_states`, `geo_cities`, `geo_postcodes` by migration
`2026_12_08_100002_geo_states_cities_postcodes.php`. Only top-level states / provinces are kept
(no sub-districts); cities and postcodes are those under them.
