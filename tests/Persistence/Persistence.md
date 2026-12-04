

# `ShmuelAKam\Greenjeans\Test\Persistence` Overview

The `ShmuelAKam\Greenjeans\Test\Persistence` namespace tree provides a test-suite for the relational database persistence layer. (See [`src/Persistence/Persistence.md`](../../src/Persistence/Persistence.md)). This test-suite can be run completely offline. In addition to the tester classes, there are helper factory classes to create test-data /objects WITHOUT calling the Geni server. This is done using the `newFromArray` factory methods of the data-object classes.

---

## Namespace Structure

```text
ShmuelAKam\Greenjeans\Tests\Persistence
├── Data            #
├── Help            #
└── Persistence.md  # This document.
```

## 1. Primary Entity Mappers (`ShmuelAKam\Greenjeans\Test\Persistence`)

Each class in the root `Persistence` namespace corresponds to a specific mapper class that has the same name (without the 'Test' part of the name, of course).

### Base Abstractions

- **`DB_MapperTestBase`**      — Base class. Extends the phpunit **TestCase.** This keeps track of the PDO, and run-ID values. Some generic helper functions.


- **`DB_LinkTableMapperTest`** — Test class for the DB_LinkTableMapper class. Like the mapper class, this does not relate to any specific object type. 


### Special case classes / files

- **`dumptable.php`**      — Contains the dumpTable function. This dumps the contents of a DB table as a formatted text table, to the shell. This function is also part of the base class, `DB_MapperTestBase`.


- **`GlobalSetup.php`**    — The bootstrap file of the Persistence test-suite. Determines the DB to be used (SQLite or MySQL) from user parameters.


- **`StartUp.php`**        — Very similar to the `GlobalSetup.php` file. Ready for users to add their own start-up code and start running.

---

## 2. PODO sub-object Mapper Tests (`ShmuelAKam\Greenjeans\Test\Persistence\Data`)

Test classes for the PODO Mappers for the  `Persistence\Data` sub-objects.

### Base Abstractions

- **`DB_SizeMapMapperTestBase`**  — Base class for the three SizeMap Mapper test classes (extends `DB_MapperTestBase`).

### Special case classes / files

- **`DB_TagMapperTest`**          — The test class for `DB_TagMapper`, which itself does not correspond to an API type class.


## 3. Factories (`ShmuelAKam\Greenjeans\Test\Persistence\Help`)

These factories create test-data /objects WITHOUT calling the Geni server. This is done using the `newFromArray` factory methods of the data-object classes.

- **`FactoryMapperBase`**     — Base class for ALL Mapper factories. Basically all that it does is have the **static** Factory-Factory. See `getFactory`, which takes the class name of the SDK object we want the factory to create, creates the factory, registers it, and returns it.


- **`FactoryMapperSizeMaps`** — This is the factory for all three size-map Mapper (rather than having three separate factories, that each have a single function.
