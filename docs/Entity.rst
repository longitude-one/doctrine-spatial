Create spatial entities
=======================

It is a good practice to use the most adapted column to store you geometric or geographic data.
If your entity have only to store points, do not use a "geometry" type, but a "point" type.
Use a geometry column only if your entity can store different types (points and lines as example)

Example1: Entity with a spatial point
-------------------------------------

Below, you will find an example to declare an entity with a ``point``. Before you need to declare the point type as
described in the :doc:`configuration section <./Configuration>`.

.. code-block:: php

    <?php

    // We declare the class of the type we want to use.
    use LongitudeOne\Spatial\PHP\Types\Geometry\Point;
    // We declare the Mapping as usual
    use Doctrine\ORM\Mapping as ORM;

    /**
     * Point entity example.
     *
     * As you can see we do not change anything in Entity and Table annotations. Feel free to use them as usual.
     *
     * @ORM\Entity
     * @ORM\Table
     */
    class PointEntity
    {
        /**
         * @var int The usual Doctrine Identifier
         *
         *  As you can see we do not change anything in Entity and Table annotations. Feel free to use it as usual.
         *
         * @ORM\Id
         * @ORM\GeneratedValue(strategy="AUTO")
         * @ORM\Column(type="integer")
         */
        protected $id;

        /**
         * @var Point
         *
         * As you can see we declare a point property of type point.
         * point shall be declared in the doctrine.yaml as a custom type.
         * Feel free to use options as usual. As example, I declared that point is not nullable. But you can
         * set it to nullable=true if you want.
         *
         * @ORM\Column(type="point", nullable=false)
         */
        protected $point;

        /**
         * Get id.
         * This is the usual Id getter.
         *
         * @return int
         */
        public function getId()
        {
            return $this->id;
        }

        /**
         * Get point.
         * This is a standard getter.
         *
         * @return Point
         */
        public function getPoint(): Point
        {
            return $this->point;
        }

        /**
         * Set point.
         * This is a fluent setter.
         *
         * @param Point $point point to set
         *
         * @return self
         */
        public function setPoint(Point $point): self
        {
            $this->point = $point;

            return $this;
        }
    }

MySQL XY values and SRIDs
-------------------------

With Spatial Types 1.0.0-RC, the existing MySQL mappings support the
following XY values:

.. list-table::
   :header-rows: 1

   * - Spatial Types values
     - Geometry mapping
     - Geography mapping
   * - Point, LineString, Polygon
     - ``geometry`` or ``point``, ``linestring``, ``polygon``
     - ``geography`` or ``geopoint``, ``geolinestring``, ``geopolygon``
   * - MultiPoint, MultiLineString, MultiPolygon
     - ``geometry`` or ``multipoint``, ``multilinestring``, ``multipolygon``
     - ``geography``
   * - GeometryCollection, including nested collections
     - ``geometry``
     - Unavailable in Spatial Types 1.0.0-RC

Use ``persist()`` and ``flush()`` to insert a value. To update it, assign a new
object and call ``flush()``. MySQL stores the supplied coordinates and SRID.
For example, ``new PointImmutable(2, 48, 4326)`` stores longitude 2 and
latitude 48. A projected value such as
``new PointImmutable(123.25, 456.5, 3857)`` stores X 123.25 and Y 456.5
without reprojection. The column must accept the SRIDs used by the
application. A nullable column also accepts ``null`` on insert and update.

Spatial Encoder produces the MySQL internal geometry value. Doctrine
binds its hexadecimal representation and writes it with ``UNHEX(?)``.
On read, ``CONCAT('0x', HEX(column))`` preserves the internal SRID prefix.
Spatial Decoder hydrates an immutable value in the mapped PHP family.
This extends the point SRID fix tracked in
`issue #17 <https://github.com/longitude-one/doctrine-spatial/issues/17>`_.

Omitting the SRID on a Spatial Types value stores MySQL SRID 0.
When a legacy Doctrine Spatial class exists for the mapped family and type,
Doctrine hydrates that class and its ``getSrid()`` returns ``null``.
Other SRID 0 values, such as a GeometryCollection, hydrate as immutable
Spatial Types values with SRID 0. For a property that must always reload as
a Spatial Types object, use an explicit nonzero SRID or accommodate both
PHP representations in the property type.

An empty GeometryCollection is supported. Writes with other empty
geometry types, XYZ, XYM, XYZM, and types outside the table fail during
conversion.

MariaDB values and SRIDs
-----------------------

The MariaDB mappings accept Spatial Types values on insert and update, and
hydrate supported spatial columns as immutable Spatial Types objects. The
mapping supplies the Geometry or Geography family. The generic ``geography``
mapping declares a MariaDB ``GEOMETRY`` column.

The supported XY types are Point, LineString, Polygon, MultiPoint,
MultiLineString, MultiPolygon, and GeometryCollection, including nested
collections. MariaDB preserves coordinate values and their X/Y order for
geographic and projected SRIDs. An explicit SRID is written to the column and
restored when Doctrine reloads it, including on rows inserted directly in SQL.
A Spatial Types value with the default SRID or an explicit SRID of 0 stores
and reloads 0. Existing writes with legacy Doctrine Spatial objects still
store SRID 0.

On writes, ``MariaDbEncoderStrategy`` produces MariaDB's SRID-prefixed bytes.
Doctrine binds their hexadecimal representation as a string and applies
``UNHEX(?)``. For reads, ``CONCAT('0x', HEX(column))`` returns an ASCII
string through PDO MySQL. Doctrine converts the hex back to bytes for
``MariaDbDecoderStrategy``. The SRID is part of the MariaDB value, whereas
``ST_AsBinary(column)`` exports standard WKB without the SRID. Use
``ST_SRID(column)`` to check the stored SRID in SQL.

Nullable columns accept SQL NULL on insert and update and hydrate it as
``null``. Empty GeometryCollections are supported. Other empty types,
XYZ, XYM, XYZM, and types outside the supported list fail during conversion.

The integration was tested with Spatial Types 1.0.0-RC.1, Spatial Encoder
1.0.0-RC.2, and Spatial Decoder 1.0.0-RC.1 on MariaDB 10.11.20 and 12.3.2.

PostgreSQL/PostGIS values and SRIDs
-----------------------------------

The existing Geometry and Geography mappings accept Spatial Types values.
Change entity property types to accept the corresponding immutable Spatial
Types classes returned by Doctrine, including when reading existing rows.
The database columns and stored data can stay as they are.

Doctrine writes EWKT using Spatial Encoder. Spatial Decoder reads Geometry
as EWKB and Geography as EWKT, preserving coordinate order and dimensions.
An explicit SRID is preserved. With the default SRID, Geometry is stored and
reloaded with SRID 0 and Geography with SRID 4326. These defaults leave the
object passed to Doctrine intact. Nullable columns hydrate SQL NULL as
``null``.

The integration was tested with Spatial Types 1.0.0-RC.1, Spatial Encoder
1.0.0-RC.1, and Spatial Decoder 1.0.0-RC.0.

SQL Server values and SRIDs
---------------------------

The ``geometry`` and ``geography`` mappings accept Point, LineString, Polygon,
MultiPoint, MultiLineString, MultiPolygon and GeometryCollection, including
nested collections. Each value has one family, SRID and coordinate layout
(XY, XYZ, XYM or XYZM). A dedicated mapping also checks the shape type.
Coordinates remain X/Y, or longitude/latitude for Geography. Doctrine never
reprojects coordinates. Use matching SRIDs in spatial predicates.

Geometry accepts SRIDs from 0 to 999999. An omitted SRID and an explicit
zero both mean 0. Geography requires an explicit SRID in SQL Server's
``sys.spatial_reference_systems`` within the native V1 range 4120–4999,
for example 4326 or 4269. An omitted or zero Geography SRID fails even
when the column mapping specifies an SRID.

Migration
~~~~~~~~~

* Update entity properties, accessors and constructors to accept immutable
  Spatial Types objects on reload. Legacy XY objects still work as inputs
  under the same SRID rules. Replace a value to update its coordinates or
  SRID, then call ``flush()``. A nullable field accepts and returns PHP ``null``.
* The generic ``geometry`` and ``geography`` column declarations are unchanged.
  Earlier versions could declare ``geopoint``, ``geolinestring`` and
  ``geopolygon`` columns as ``GEOMETRY``. These mappings now declare
  ``GEOGRAPHY``. Inspect the actual columns before deploying the new mappings.
* For each affected ``GEOMETRY`` column, confirm the source reference system
  and coordinate order from your data source. Earlier writes could discard
  the supplied SRID. If the data is planar, retain a Geometry mapping or
  transform the coordinates separately. Changing the SRID alone cannot
  transform coordinates.
* To migrate geographic data, populate a replacement ``GEOGRAPHY`` column
  using the verified longitude, latitude and supported SRID. Preserve NULL
  and check ring orientation, validity, dimensions, ``STSrid`` and
  ``AsTextZM()`` before switching columns. Keep the original data until
  you have verified the migration. Never reinterpret raw Geometry bytes as
  Geography bytes, since Geography stores latitude first.

Storage and query limits
~~~~~~~~~~~~~~~~~~~~~~~~

Doctrine selects one format for the entire object. SQL NULL bypasses the
codecs. An empty object remains a spatial value.

1. If no descendant has coordinates, native V1 bytes preserve the declared
   dimension and all empty members. SQL Server casts the bytes to the
   mapped family.
2. If a populated collection contains a Point EMPTY anywhere, including in
   a MultiPoint, ``STGeomFromText`` receives SQL Server WKT. For example,
   ``MULTIPOINT (EMPTY, (2 48 NULL 59))`` preserves a measure without Z.
   Only this text conversion may change negative zero to positive zero.
3. All other populated values use ISO WKB with ``STGeomFromWKB``. An empty
   LineString, Polygon or MultiPoint alongside a populated Point stays on
   this path.

Each constructor receives the actual SRID. The write expression checks
``STIsValid()`` and the native version before storing a value. Invalid shapes,
empty vertices, missing ordinates, curves, FullGlobe and V2 values fail.
Even valid Geography values can require V2, including near-antipodal lines
and polygons covering more than a hemisphere. Check existing data before
upgrading. The native decoder rejects invalid or unsupported rows.

With the native ``sqlsrv`` driver, set the DBAL connection option
``'charset' => 'UTF-8'`` for text parameters. With the default character
set, SQL Server can reject a nine-character ``STRelate`` pattern with
error 24109. This option leaves the binary read projection unchanged.

Direct DBAL access
~~~~~~~~~~~~~~~~~~

The ORM applies the type's SQL expressions automatically. DBAL 4.6
``Connection::insert()`` and ``update()`` do not. For direct DBAL writes,
use the registered type and its SQL expression together. Assuming a
registered ``geography`` mapping and an existing row with ID 1, the following
example updates and reads a point.

.. code-block:: php

    use Doctrine\DBAL\Types\Type;
    use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable;

    $type = Type::getType('geography');
    $platform = $connection->getDatabasePlatform();
    $write = $type->convertToDatabaseValueSQL('?', $platform);
    $statement = $connection->prepare("UPDATE places SET location = {$write} WHERE id = 1");
    $statement->bindValue(1, new PointImmutable(2, 48, 4326), $type);
    $statement->executeStatement();

    $read = $type->convertToPHPValueSQL('location', $platform);
    $bytes = $connection->fetchOne("SELECT {$read} FROM places WHERE id = 1");
    $location = $type->convertToPHPValue($bytes, $platform);

PDO_SQLSRV and SQLSRV bind one private string per non-null value. It carries
a format tag, the constructor SRID when needed and either text or hex bytes.
Do not pass that parameter directly to a DQL function expecting WKT or WKB.
For scalar queries, use ``STSrid`` for the stored SRID and ``AsTextZM()`` for
text with optional ordinates. For hydration, the read expression always
projects ``CAST(location AS varbinary(max))``. Pass the raw string or stream
to the type without hex conversion or character decoding.

The SQL Server persistence tests used SQL Server 2017 (14.0.3530.2),
2022 (16.0.4335.5) and 2025 (17.0.5075.4), PHP 8.4.24, PDO_SQLSRV
and SQLSRV 5.13.3, DBAL 4.6.0 and ORM 3.8.0. The spatial packages were
Spatial Types 1.0.0-RC.1, Spatial Encoder 1.0.0-RC.3 and Spatial Decoder
1.0.0-RC.2.

Seven examples with each geometric spatial types
---------------------------------------------------------------

The `Fixtures directory`_ creates some spatial entities for our tests. Inside this directory, you will find a lot of 
entities which are implementing geometric properties:

* Entity with a `geometric`_ type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/NoHintGeometryEntity.php>`
* Entity with a `geometric linestring`_ type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/LineStringEntity.php>`
* Entity with a `geometric multilinestring`_  type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/MultiLineStringEntity.php>`
* Entity with a `geometric multipoint`_  type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/MultiPointEntity.php>`
* Entity with a `geometric multipolygon`_ type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/MultiPolygonEntity.php>`
* Entity with a `geometric point`_ type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/PointEntity.php>`
* Entity with a `geometric polygon`_ type. :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/PolygonEntity.php>`

Four examples with each geographic spatial types
---------------------------------------------------------------

The `Fixtures directory`_ creates some spatial entities for our tests. Inside this directory, you will find a lot of
entities which are implementing geographic properties:

* Entity with a `geographic`_ type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeographyEntity.php>`
* Entity with a `geographic linestring`_ type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeoLineStringEntity.php>`
* Entity with a `geographic point`_  type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeoPointSridEntity.php>`
* Entity with a `geographic polygon`_  type, :download:`download <https://raw.githubusercontent.com/longitude-one/doctrine-spatial/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeoPolygonEntity.php>`

.. _Fixtures directory: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures
.. _geographic: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeographyEntity.php
.. _geographic linestring: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeoLineStringEntity.php
.. _geographic point: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeoPointSridEntity.php
.. _geographic polygon: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/GeoPolygonEntity.php
.. _geometric: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/NoHintGeometryEntity.php
.. _geometric linestring: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/LineStringEntity.php
.. _geometric multilinestring: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/MultiLineStringEntity.php
.. _geometric multipoint: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/MultiPointEntity.php
.. _geometric multipolygon: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/MultiPolygonEntity.php
.. _geometric point: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/PointEntity.php
.. _geometric polygon: https://github.com/longitude-one/doctrine-spatial/tree/main/tests/LongitudeOne/Spatial/Tests/Fixtures/PolygonEntity.php
