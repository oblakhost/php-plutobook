PHP_ARG_WITH([plutobook], [whether to build the PlutoBook extension],
  [AS_HELP_STRING([--with-plutobook], [Build the PlutoBook HTML-to-PDF extension])], [yes])

if test "$PHP_PLUTOBOOK" != "no"; then
  dnl src/document.c refuses ZTS outside Windows. Say so before pkg-config looks for
  dnl PlutoBook, or PIE's source fallback ends in a misleading "plutobook not found".
  AS_VAR_IF([PHP_THREAD_SAFETY], [yes], [AC_MSG_ERROR([Thread-safe (ZTS) PHP is not supported on Linux yet.
Use a non-thread-safe PHP build. Official php Docker images for PHP 8.6 are
thread-safe; use the 8.6-nts image, or an 8.5 or older image.])])

  PKG_CHECK_MODULES([PLUTOBOOK], [plutobook = 0.21.0])
  PHP_EVAL_INCLINE([$PLUTOBOOK_CFLAGS])
  PHP_EVAL_LIBLINE([$PLUTOBOOK_LIBS], [PLUTOBOOK_SHARED_LIBADD])

  dnl The binding downloads remote assets through libcurl itself. PHP's curl extension
  dnl and PlutoBook's optional curl support are not used.
  PKG_CHECK_MODULES([CURL], [libcurl >= 7.68.0], [],
    [AC_MSG_ERROR([libcurl 7.68.0 or newer with HTTP and HTTPS support is required.
Install the libcurl development package (for example libcurl4-openssl-dev or
libcurl-devel), or point PKG_CONFIG_PATH at its libcurl.pc.])])
  AC_MSG_CHECKING([whether libcurl supports HTTP and HTTPS])
  dnl pkgconf 1.4 (EL8) keeps the quotes around the list, so "HTTP HTTPS" would match neither.
  plutobook_curl_protocols=`$PKG_CONFIG --variable=supported_protocols libcurl 2>/dev/null | tr -d '"'`
  case " $plutobook_curl_protocols " in
    *" HTTP "*)
      case " $plutobook_curl_protocols " in
        *" HTTPS "*) AC_MSG_RESULT([yes]) ;;
        *) AC_MSG_ERROR([libcurl was built without HTTPS (TLS) support: $plutobook_curl_protocols]) ;;
      esac
      ;;
    "  ") AC_MSG_RESULT([unknown, libcurl.pc does not list its protocols]) ;;
    *) AC_MSG_ERROR([libcurl was built without HTTP support: $plutobook_curl_protocols]) ;;
  esac
  PHP_EVAL_INCLINE([$CURL_CFLAGS])
  PHP_EVAL_LIBLINE([$CURL_LIBS], [PLUTOBOOK_SHARED_LIBADD])

  PHP_SUBST([PLUTOBOOK_SHARED_LIBADD])
  PHP_NEW_EXTENSION([plutobook], [src/document.c src/options.c src/assets.c src/network.c], [$ext_shared])
fi
