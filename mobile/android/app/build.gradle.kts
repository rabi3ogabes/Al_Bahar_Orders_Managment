import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Firebase is optional: apply google-services only when the config exists, so
// the app builds (with push disabled) before Firebase is set up.
// Supports per-flavour files at src/<flavor>/google-services.json.
if (file("google-services.json").exists() || listOf("dev", "staging", "prod").any { file("src/$it/google-services.json").exists() }) {
    apply(plugin = "com.google.gms.google-services")
}

// Release signing from android/key.properties (never committed).
val keystoreProperties = Properties().apply {
    val f = rootProject.file("key.properties")
    if (f.exists()) f.inputStream().use { load(it) }
}

android {
    namespace = "qa.albahar.customer"
    buildFeatures {
        resValues = true
    }
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        // Required by flutter_local_notifications.
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        applicationId = "qa.albahar.customer"
        minSdk = maxOf(flutter.minSdkVersion, 23)
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        resValue("string", "app_link_host", "albahar.qa")
    }

    // Plugins' own native libraries (the barcode scanner's alone is 3-6 MB per CPU type) are packed for every CPU type:
    // Flutter's Gradle plugin resets ndk.abiFilters to all its CPU types, whatever --target-platform says. Leave out the
    // folders of the CPU types this build is not for, so the 64-bit APK carries no 32-bit or x86 copies and the 32-bit APK
    // no 64-bit ones (measured in b114/b115: 8.7 MB of them in the 64-bit customer APK). Without --target-platform
    // (a plain `flutter build apk`, `flutter run`) nothing is left out.
    val abiOf = mapOf(
        "android-arm" to "armeabi-v7a", "android-arm64" to "arm64-v8a",
        "android-x64" to "x86_64", "android-x86" to "x86",
    )
    val buildAbis = (project.findProperty("target-platform") as String?)
        ?.split(",")?.mapNotNull { abiOf[it.trim()] }.orEmpty().toSet()
    if (buildAbis.isNotEmpty()) {
        packaging {
            jniLibs {
                excludes += (abiOf.values.toSet() - buildAbis).map { "lib/$it/**" }
            }
        }
    }

    // Three apps from one codebase: customer, driver and branch staff (each with its own id, name and icon),
    // each in dev / staging / prod. Flutter flavour names combine them, e.g. `driverProd`, `customerStaging`.
    flavorDimensions += listOf("app", "env")
    productFlavors {
        create("customer") {
            dimension = "app"
        }
        create("driver") {
            dimension = "app"
            applicationId = "qa.albahar.driver"
        }
        create("staff") {
            dimension = "app"
            applicationId = "qa.albahar.staff"
        }
        create("dev") {
            dimension = "env"
            applicationIdSuffix = ".dev"
            versionNameSuffix = "-dev"
        }
        create("staging") {
            dimension = "env"
            applicationIdSuffix = ".staging"
            versionNameSuffix = "-staging"
        }
        create("prod") {
            dimension = "env"
        }
    }

    signingConfigs {
        create("release") {
            if (keystoreProperties.isNotEmpty()) {
                keyAlias = keystoreProperties["keyAlias"] as String
                keyPassword = keystoreProperties["keyPassword"] as String
                storeFile = file(keystoreProperties["storeFile"] as String)
                storePassword = keystoreProperties["storePassword"] as String
            }
        }
    }

    buildTypes {
        release {
            signingConfig = if (keystoreProperties.isNotEmpty()) {
                signingConfigs.getByName("release")
            } else {
                // Allows `flutter run --release` locally; never ship this.
                signingConfigs.getByName("debug")
            }
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.5")
}

flutter {
    source = "../.."
}
