# `ShmuelAKam\Greenjeans\Tests\Api` Overview

The `ShmuelAKam\Greenjeans\Tests\Api` namespace tree provides a phpunit test-suite for the SDK. There is a test class for each of the higher-level SDK classes. In addition to this base there are helper factory classes to create test-data /objects. There is a "shredder" mechanism to collect and later delete all of the test objects created on the Geni server. In order to also support offline testing there is a whole set of mocker classes and engine to simulate the Geni server by returning recorded fixture files.

This test-suite is completely independent of the `Persistence` test-suite.

---

## Namespace Structure

```text
ShmuelAKam\Greenjeans\Tests\Api
├── Api.md   # This document.
├── Core     # The mocking engine - replacement classes for the API_Wrapper class.
├── files    # multimedia files and documents for testing the media classes.
├── fixtures # Over 5000 JSON files of actual server replies to ~100 API end-points.
├── Help     # Data factories and Shredder mechanism classes.
├── log      # Temporary log files created by the Shredders to track objects. These
               are deleted after the Shredder runs.
└── Mockery  # Where we keep the Mock classes. Each class generates the replies for
               the end-points of a type of API object (Document, Profile, Project, etc.).
```

---

## 1. Root Domain Entities (`ShmuelAKam\Greenjeans\Tests\Api`)

Classes in the root `Api` namespace represent test-classes for the primary SDK classes.

### Base Abstractions

- **`API_BaseTest`**   — Base class. Extends the phpunit **TestCase.** Mostly generic data-providers and helper functions.

### Special case classes / files

- **`API_ProfileTestUpdate`** — In addition to the basic **`API_ProfileTest`** file, that tests all the functions of the SDK object, this file is dedicated to the `profile->update()` and how many of the other functions, mostly setters interact with the server through it.


- **`GlobalSetup.php`**      — The bootstrap file of the API test-suite. Determines the run-mode and logging settings from user parameters.


- **`TestProfiles`**         — Four complete profiles in the form of php arrays. Used for testing API_Profile.


- **`TestData`, `TestVars`** — Additional variables for testing API_Profile.


> **Test Coding style/structure:**
> Pretty straighforward. Each test is divided into three parts using line comments. The parts are anything needed to set up the test, the API call(s) being tested, and assert the results. This makes the tests MUCH easier to read.

```php
    public function testSomething(): void
    {
        ... set-up code
        // --------------------------------------------------
        make API test calls
        // --------------------------------------------------
        ... validate test results
    }
```

---

## 2. Core (`ShmuelAKam\Greenjeans\Tests\Api\Core`)

This namespace is for the **RECORDING** (online) and **MOCKING** (offline) run modes. It contains the following three classes which serve as drop-in replacements for the regular `API_Wrapper` classes. This enables the system to record the replies as JSON fixture files, and "replay" them in mocking mode.

- **`API_WrapperTesting`**  — Extends `API_Wrapper`. Abstract base class for the mocking engine. Contains the three functions that drive the engine:

> - **`getRelativeDirectory`:** - Convert the API call's URL into a path to the API end-point directory, where the mocker file is supposed to be.
>
> - **`generateStableHash`:**   - Consistently makes an md5 hash from the API call's parameters, so that both the Mocker and the Recorder use the same file names.
>
> - **`getFixturePath`:**       - Returns the FULL path to the fixture file is.

- **`API_WrapperRecorder`** — Records the JSON replies from the Geni server, and saves them to the local server, using the functions from `API_WrapperTesting`, so that they can be played back by the mocker engine. This is done by **wrapping** a regular instance of `API_Wrapper` class. This way it can pass through the API calls to the API_Wrapper, intercept the replies from the server and record them. On construction, it registers itself as the wrapper singleton, so that all calls made to the server go through it. The key function is:

> - **`recordResponse`:** - As name implies, it takes the API call, and the response. Using both to create the fixture file.

- **`API_WrapperMocker`**   — This is a drop-in replacement for the `API_Wrapper` class. When it receives an API call, it hashes the call parameters (see `API_WrapperTesting` above), and uses those to find the fixture file. It then returns this as a response to the call. The key function is:

> - **`loadFixture`:** - Find and read the response file into memory.

---

## 3. Factories and Shredders (`ShmuelAKam\Greenjeans\Tests\Api\Help`)

This namespace is for **NORMAL** online testing. It contains data factories that make API calls in order to generate test objects for the various test classes. When creating an object, the factories pass its object ID to the Shredder mechanism which records it to a file. After the test-suite finishes running, the registered shutdown function (see end of `GlobalSetup.php`) calls the factories to activate the shredding mechanism. This reads the files and calls the relevant function for the API `delete` operation for each listed object.

There are tests that create or delete objects directly, for example when it's the object creation/delete itself that is being tested. It is these tests responsibility to call the FactoryBase `logCreate()` or `logDelete()` functions.

### Base Abstractions

- **`FactoryBase`**    — Base class for all factories. Includes generic helper functions. Contains the static factory-factory function: `getFactory`, which takes the class name of the SDK object we want the factory to create, creates the factory registers it and returns it.


- **`ShredderBase`**   — Base class for all shredders. Contains almost ALL of the shredder logic. The derived classes just need to implement, which calls the object specific delete function.

```php
    protected function shredObject (string $objectID): Shred_Result
```

### Special case classes

- **`ShredderDummy`**  — This is a dummy class that does nothing. It is used by factories for objects that do NOT require shredding, either because they are sub-objects or API_PhotoAlbum which does not have a delete function at all.


- **`Reflectrovitch`** — This is a pseudo-Reflection class. It retrieves values from objects by parsing print_r output. Currently these function are used only by `API_ProfileTest`.

---

## 4. Mocking classes (`ShmuelAKam\Greenjeans\Tests\Api\Mockery`)

The namespace `Mockery` is where all of the Mocking classes live. There is mocker class for each high-level SDK/API object. Each such contains functions for each of the API end-points. When in Mocking mode, the mocking engine uses the API call's URL to find which function must be called. In theory all that these end-point functions need to do, is use the engine to identify which fixture file needs to be returned. In practice it's more complicated. There's a lot of test-object management going on because many tests involve multiple objects.

### Base Abstractions

- **`API_BaseMocker`**   — This class is the core routing and state-management engine for the Geni API Mocking framework. It parses the intercepted API request URLs into resource types, target subject IDs, and end-point actions. It then dispatches execution to resource-specific concrete mockers (with static JSON fixture fallback), and maintains an isolated, in-memory data store of simulated API entities, relational lists, and auto-incremented IDs across the lifecycle of a single PHPUnit test.


- **`API_MediaMocker`**   — This is the base class for the three media type mockers, and implements **almost all** of their end-points.


### Special case classes

- **`API_DefaultMocker`** — This is a catch-all mocker for any object type or implement that is not identified, or not implemented. All that it does is return the "object" that it was sent.


- **`API_ListMocker`**    — This is not a "real" mocker, as it does NOT represent a 'resource type'. Instead it is called and used by the other mockers to generate replies for the end-points that return a list (which the SDK then translates into the API_List... classes.
It used two dedicated fixtures for this, for ID-only lists and for lists that
return a list of objects.
