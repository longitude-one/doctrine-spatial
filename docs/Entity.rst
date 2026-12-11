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
