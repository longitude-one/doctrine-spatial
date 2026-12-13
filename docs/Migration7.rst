Upgrade to Doctrine Spatial 7.0
===============================

Doctrine Spatial writes public Spatial Types objects and hydrates immutable
Spatial Types objects. Update entity properties, accessors, and all call sites
that construct the former ``LongitudeOne\Spatial\PHP\Types`` values.

Migrate a point property
------------------------

The old Geometry ``Point`` import becomes
``LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable``.
Use the public ``PointInterface`` for the property to accept multiple point
implementations. Keep the existing Doctrine ``point`` mapping, registered as
described in :doc:`Configuration`.

.. code-block:: php

    use Doctrine\ORM\Mapping as ORM;
    use LongitudeOne\SpatialTypes\Interfaces\PointInterface;
    use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;

    #[ORM\Entity]
    class Place
    {
        #[ORM\Id]
        #[ORM\GeneratedValue]
        #[ORM\Column]
        private int $id;

        public function __construct(
            #[ORM\Column(type: 'point')]
            private PointInterface $location,
        ) {
        }

        public function getId(): int
        {
            return $this->id;
        }

        public function getLocation(): PointInterface
        {
            return $this->location;
        }

        public function moveTo(PointInterface $location): void
        {
            $this->location = $location;
        }
    }

    $place = new Place(new PointImmutable(2, 48, 4326));
    $entityManager->persist($place);
    $entityManager->flush();

    $id = $place->getId();
    $entityManager->clear();
    $reloaded = $entityManager->find(Place::class, $id);

The constructor takes X, Y, and the optional SRID. Here X is longitude and
Y is latitude in the geographic reference system EPSG:4326. Select a value
and SRID accepted by the database column. To update the point, pass a new
value to ``moveTo()`` and call ``flush()``.

SRID behavior by database
-------------------------

.. list-table::
   :header-rows: 1

   * - Database
     - With an explicit supported SRID
     - With SRID omitted or set to 0
   * - MySQL
     - The supported XY mapping stores and reloads the supplied SRID.
     - Stores and reloads 0, including rows written by previous versions.
   * - MariaDB
     - The supported XY mapping stores and reloads the supplied SRID.
     - Stores and reloads 0.
   * - PostgreSQL/PostGIS
     - Geometry and Geography store and reload the supplied SRID.
     - Geometry uses 0. Geography uses 4326.
   * - SQL Server
     - Geometry and Geography store and reload the supplied SRID.
     - Geometry uses 0. Geography requires an explicit supported SRID,
       such as 4326 or 4269.

Doctrine Spatial preserves coordinates and performs no reprojection.
Geometry and Geography are separate families in Spatial Types. Use the
matching class from the corresponding namespace.

On SQL Server, inspect columns created with the ``geopoint``,
``geolinestring`` or ``geopolygon`` mappings. Older Doctrine Spatial versions
could declare those columns as ``GEOMETRY``. Doctrine Spatial 7.0 declares
``GEOGRAPHY`` for those mappings. See :doc:`Entity` for platform details and
migration guidance.
