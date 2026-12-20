# R8 reports this optional SLF4J binding as missing through transitive Android libraries.
-dontwarn org.slf4j.impl.StaticLoggerBinder

# Flutter references Play Core deferred-component classes we do not ship.
-dontwarn com.google.android.play.core.**
