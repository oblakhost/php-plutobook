// SPDX-License-Identifier: Apache-2.0
#include "binding.h"
#include "ext/standard/url.h"
#include "main/fopen_wrappers.h"
#include <errno.h>
#include <fcntl.h>
#ifdef PHP_WIN32
#include "assets_win32.h"
#include <io.h>
#else
#include <sys/vfs.h>
#include <unistd.h>
#ifndef PROC_SUPER_MAGIC
#define PROC_SUPER_MAGIC 0x9fa0
#endif
#endif

// Reason codes are public API through Document::getResourceErrors(); keep them stable.
static const struct {
	const char *code;
	const char *description;
} php_plutobook_asset_reasons[] = {
    [PHP_PLUTOBOOK_ASSET_OK] = {"", ""},
    [PHP_PLUTOBOOK_ASSET_NETWORK_DISABLED] = {"network-disabled",
                                              "network access needs allowedHosts"},
    [PHP_PLUTOBOOK_ASSET_UNSUPPORTED_SCHEME] = {"unsupported-scheme", "unsupported URL scheme"},
    [PHP_PLUTOBOOK_ASSET_NO_BASE_URL] = {"no-base-url",
                                         "local files need a baseUrl or documentRoot directory"},
    [PHP_PLUTOBOOK_ASSET_INVALID_URL] = {"invalid-url", "malformed URL"},
    [PHP_PLUTOBOOK_ASSET_MISSING] = {"missing", "file not found"},
    [PHP_PLUTOBOOK_ASSET_OPEN_BASEDIR] = {"open-basedir", "blocked by open_basedir"},
    [PHP_PLUTOBOOK_ASSET_OUTSIDE_BASE] = {"outside-base", "outside the asset directory"},
    [PHP_PLUTOBOOK_ASSET_VERIFICATION_FAILED] = {"verification-failed",
                                                 "path changed during the checks"},
    [PHP_PLUTOBOOK_ASSET_NOT_REGULAR_FILE] = {"not-regular-file", "not a regular file"},
    [PHP_PLUTOBOOK_ASSET_EMPTY] = {"empty", "empty file"},
    [PHP_PLUTOBOOK_ASSET_TOO_LARGE] = {"too-large", "larger than plutobook.max_asset_size"},
    [PHP_PLUTOBOOK_ASSET_PERMISSION_DENIED] = {"permission-denied", "not readable by PHP"},
    [PHP_PLUTOBOOK_ASSET_READ_ERROR] = {"read-error", "read failed"},
    [PHP_PLUTOBOOK_ASSET_HOST_NOT_ALLOWED] = {"host-not-allowed", "host not in allowedHosts"},
    [PHP_PLUTOBOOK_ASSET_BLOCKED_ADDRESS] = {"blocked-address", "internal network address"},
    [PHP_PLUTOBOOK_ASSET_HTTP_ERROR] = {"http-error", "HTTP error status"},
    [PHP_PLUTOBOOK_ASSET_REDIRECT_ERROR] = {"redirect-error", "redirect refused"},
    [PHP_PLUTOBOOK_ASSET_TLS_ERROR] = {"tls-error", "TLS or certificate error"},
    [PHP_PLUTOBOOK_ASSET_TIMEOUT] = {"timeout", "request timed out"},
    [PHP_PLUTOBOOK_ASSET_NETWORK_ERROR] = {"network-error", "network error"},
    [PHP_PLUTOBOOK_ASSET_NO_FONTS] = {"no-fonts", "no fonts were found"},
};

// The extension table PlutoBook's own loaders use. Only SVG needs a type to be decoded;
// bitmaps are recognised by content and text resources ignore it.
const char *php_plutobook_mime_from_path(const char *path, size_t length)
{
	static const struct {
		const char *extension;
		const char *mime;
	} types[] = {{"xhtml", "application/xhtml+xml"},
	             {"html", "text/html"},
	             {"htm", "text/html"},
	             {"txt", "text/plain"},
	             {"css", "text/css"},
	             {"xml", "text/xml"},
	             {"jpeg", "image/jpeg"},
	             {"jpg", "image/jpeg"},
	             {"png", "image/png"},
	             {"webp", "image/webp"},
	             {"svg", "image/svg+xml"},
	             {"gif", "image/gif"},
	             {"bmp", "image/bmp"}};
	const char *dot = NULL;
	for (size_t i = length; i-- > 0 && path[i] != '/';) {
		if (path[i] == '.') {
			dot = path + i + 1;
			break;
		}
	}
	for (size_t i = 0; dot && i < sizeof(types) / sizeof(types[0]); i++) {
		size_t size = strlen(types[i].extension);
		if ((size_t)(path + length - dot) == size && !strncasecmp(dot, types[i].extension, size)) {
			return types[i].mime;
		}
	}
	return "";
}

static php_plutobook_asset_status php_plutobook_decode_file_url(const char *url,
                                                                char decoded[MAXPATHLEN])
{
	if (strncmp(url, "file:///", 8) != 0) {
		return PHP_PLUTOBOOK_ASSET_INVALID_URL;
	}
	const char *path = url + sizeof("file://") - 1;
	size_t length = strcspn(path, "?#");
	if (length >= MAXPATHLEN) {
		return PHP_PLUTOBOOK_ASSET_INVALID_URL;
	}
	memcpy(decoded, path, length);
	decoded[length] = '\0';
	size_t decoded_length = php_raw_url_decode(decoded, length);
	return strlen(decoded) == decoded_length ? PHP_PLUTOBOOK_ASSET_OK
	                                         : PHP_PLUTOBOOK_ASSET_INVALID_URL;
}

// Only local file URLs reach the filesystem. Inline data URLs are decoded by PlutoBook.
// With a document root, the URL path is joined below it before resolution; any ".."
// that escapes the root is caught afterwards by the confinement check on the real path.
static php_plutobook_asset_status php_plutobook_resolve_file(const char *url, const char *root,
                                                             char resolved[MAXPATHLEN])
{
	char decoded[MAXPATHLEN];
	php_plutobook_asset_status status = php_plutobook_decode_file_url(url, decoded);
	if (status != PHP_PLUTOBOOK_ASSET_OK) {
		return status;
	}
#ifdef PHP_WIN32
	return php_plutobook_win_path(decoded, root, resolved);
#else
	char joined[MAXPATHLEN];
	const char *path = decoded;
	if (root) {
		int length =
		    snprintf(joined, sizeof(joined), "%s%s", strcmp(root, "/") ? root : "", decoded);
		if (length < 0 || (size_t)length >= sizeof(joined)) {
			return PHP_PLUTOBOOK_ASSET_INVALID_URL;
		}
		path = joined;
	}
	if (VCWD_REALPATH(path, resolved) == NULL) {
		return PHP_PLUTOBOOK_ASSET_MISSING;
	}
	return php_check_open_basedir_ex(resolved, 0) == 0 ? PHP_PLUTOBOOK_ASSET_OK
	                                                   : PHP_PLUTOBOOK_ASSET_OPEN_BASEDIR;
#endif
}

#ifndef PHP_WIN32
static php_plutobook_asset_status php_plutobook_open_error(int error)
{
	switch (error) {
	case ENOENT:
		return PHP_PLUTOBOOK_ASSET_MISSING;
	case EACCES:
	case EPERM:
		return PHP_PLUTOBOOK_ASSET_PERMISSION_DENIED;
	case ELOOP:
	case ENOTDIR:
	case ENXIO:
		return PHP_PLUTOBOOK_ASSET_VERIFICATION_FAILED;
	default:
		return PHP_PLUTOBOOK_ASSET_READ_ERROR;
	}
}

// Open the directory that holds the last component of a canonical relative path, one
// component at a time with O_NOFOLLOW. realpath() already resolved every symlink, so a
// symlink met here was swapped in after the realpath() and open_basedir checks and the
// walk fails. Unlike reading /proc/self/fd links, this works without /proc (FPM chroot).
// On success *leaf points into path and the caller owns the returned descriptor.
static int php_plutobook_open_parent(int root, const char *path, const char **leaf)
{
	int current = fcntl(root, F_DUPFD_CLOEXEC, 0);
	const char *slash;
	while (current >= 0 && (slash = strchr(path, '/')) != NULL) {
		char name[MAXPATHLEN];
		size_t length = (size_t)(slash - path);
		int next = -1;
		if (length && length < sizeof(name)) {
			memcpy(name, path, length);
			name[length] = '\0';
			next = openat(current, name, O_PATH | O_DIRECTORY | O_NOFOLLOW | O_CLOEXEC);
		} else {
			errno = ENOENT;
		}
		int error = errno;
		close(current);
		errno = error;
		current = next;
		path = slash + 1;
	}
	*leaf = path;
	return current;
}

// Pin a canonical absolute directory path without following symlinks.
static int php_plutobook_open_directory(const char *resolved)
{
	int root = open("/", O_PATH | O_DIRECTORY | O_CLOEXEC);
	if (root < 0 || !strcmp(resolved, "/")) {
		return root;
	}
	const char *leaf = NULL;
	int parent = php_plutobook_open_parent(root, resolved + 1, &leaf);
	close(root);
	if (parent < 0) {
		return -1;
	}
	int directory = openat(parent, leaf, O_PATH | O_DIRECTORY | O_NOFOLLOW | O_CLOEXEC);
	close(parent);
	return directory;
}

#endif

void php_plutobook_close_directory(php_plutobook_directory directory)
{
#ifdef PHP_WIN32
	CloseHandle(directory);
#else
	close(directory);
#endif
}

#define PHP_PLUTOBOOK_ROOT_ERROR                                                                   \
	"must be a file:/// URL ending in / for an accessible local directory"

// Resolve base to the canonical path of a local directory. Nothing is opened yet: see
// php_plutobook_pin_root().
zend_string *php_plutobook_asset_root(zend_string *base, uint32_t arg)
{
	const char *url = ZSTR_VAL(base);
	char resolved[MAXPATHLEN];
	if (ZSTR_LEN(base) && strlen(url) == ZSTR_LEN(base) && !strpbrk(url, "?#") &&
	    url[ZSTR_LEN(base) - 1] == '/' &&
	    php_plutobook_resolve_file(url, NULL, resolved) == PHP_PLUTOBOOK_ASSET_OK) {
		return zend_string_init(resolved, strlen(resolved), 0);
	}
	zend_argument_value_error(arg, PHP_PLUTOBOOK_ROOT_ERROR);
	return NULL;
}

// Open the directory a resolved root names. Until its owner holds the handle, the caller must
// not allocate, or must close the handle in a zend_catch (php_plutobook_virtual_base): PHP
// releases before the delayed memory errors bail out of an allocation at memory_limit, and
// the unwinding would skip the close.
bool php_plutobook_pin_root(const zend_string *root, php_plutobook_directory *directory,
                            uint32_t arg)
{
	*directory = php_plutobook_open_directory(ZSTR_VAL(root));
	if (*directory == PHP_PLUTOBOOK_INVALID_DIRECTORY) {
		zend_argument_value_error(arg, PHP_PLUTOBOOK_ROOT_ERROR);
		return false;
	}
	return true;
}

// A normalized drive root or filesystem root ends in a slash. Other roots must match
// a whole path component. Return the suffix without its leading separator.
const char *php_plutobook_relative_path(const zend_string *root, const char *path)
{
	const size_t length = ZSTR_LEN(root) - (ZSTR_VAL(root)[ZSTR_LEN(root) - 1] == '/');
#ifdef PHP_WIN32
	int comparison = strncasecmp(path, ZSTR_VAL(root), length);
#else
	int comparison = strncmp(path, ZSTR_VAL(root), length);
#endif
	if (comparison || (path[length] && path[length] != '/')) {
		return NULL;
	}
	return path + length + (path[length] == '/');
}

// The base URL PlutoBook sees in documentRoot mode: the base directory's path below the
// root, percent-encoded per segment, as a file URL whose "/" is the document root.
static zend_string *php_plutobook_build_virtual_base(zend_string *root, zend_string *base)
{
	if (!base) {
		return zend_string_init("file:///", sizeof("file:///") - 1, 0);
	}
	zend_string *resolved = php_plutobook_asset_root(base, 2);
	php_plutobook_directory directory = PHP_PLUTOBOOK_INVALID_DIRECTORY;
	if (!resolved || !php_plutobook_pin_root(resolved, &directory, 2)) {
		if (resolved) {
			zend_string_release(resolved);
		}
		return NULL;
	}
	// Only checks that the base is an accessible directory, as without documentRoot.
	php_plutobook_close_directory(directory);
	const char *relative = php_plutobook_relative_path(root, ZSTR_VAL(resolved));
	if (!relative) {
		zend_string_release(resolved);
		zend_argument_value_error(2, "must be a directory inside documentRoot");
		return NULL;
	}
	// Encoding turns a byte into at most three, and each segment gains a slash. Built by hand
	// because PHP's inline smart_str helpers need a newer patch release than the module supports.
	static const char scheme[] = "file:///";
	zend_string *url = zend_string_safe_alloc(4, strlen(relative), sizeof(scheme) - 1, false);
	char *end = ZSTR_VAL(url);
	memcpy(end, scheme, sizeof(scheme) - 1);
	end += sizeof(scheme) - 1;
	while (*relative) {
		size_t length = strcspn(relative, "/");
		if (length) {
			zend_string *segment = php_raw_url_encode(relative, length);
			memcpy(end, ZSTR_VAL(segment), ZSTR_LEN(segment));
			end += ZSTR_LEN(segment);
			*end++ = '/';
			zend_string_release(segment);
		}
		relative += length;
		if (*relative) {
			relative++;
		}
	}
	zend_string_release(resolved);
	*end = '\0';
	return zend_string_truncate(url, (size_t)(end - ZSTR_VAL(url)), false);
}

// Called with documentRoot already pinned, so its errors come before baseUrl's. That handle
// stays the caller's, but a bailout while this allocates closes it first.
zend_string *php_plutobook_virtual_base(zend_string *root, zend_string *base,
                                        php_plutobook_directory pinned)
{
	// Volatile: written inside zend_try and read after it.
	zend_string *volatile url = NULL;
	zend_try
	{
		url = php_plutobook_build_virtual_base(root, base);
	}
	zend_catch
	{
		php_plutobook_close_directory(pinned);
		zend_bailout();
	}
	zend_end_try();
	return url;
}

static php_plutobook_asset_status php_plutobook_scheme(const char *url)
{
	if (!strncasecmp(url, "file:", 5)) {
		return PHP_PLUTOBOOK_ASSET_OK;
	}
	if (!strncasecmp(url, "http:", 5) || !strncasecmp(url, "https:", 6)) {
		return PHP_PLUTOBOOK_ASSET_NETWORK_DISABLED;
	}
	return PHP_PLUTOBOOK_ASSET_UNSUPPORTED_SCHEME;
}

#ifndef PHP_WIN32
static php_plutobook_asset_status php_plutobook_check_file(const struct stat *st)
{
	if (!S_ISREG(st->st_mode)) {
		return PHP_PLUTOBOOK_ASSET_NOT_REGULAR_FILE;
	}
	if (st->st_size == 0) {
		return PHP_PLUTOBOOK_ASSET_EMPTY;
	}
	// Asset bytes are native allocations outside memory_limit, so enforce the cap before reading.
	const zend_long limit = PLUTOBOOK_G(max_asset_size);
	if (st->st_size > INT_MAX || (limit && st->st_size > limit)) {
		return PHP_PLUTOBOOK_ASSET_TOO_LARGE;
	}
	return PHP_PLUTOBOOK_ASSET_OK;
}

// Open the inode behind an O_PATH descriptor for reading, through procfs. Only a real procfs
// is trusted, so a fake /proc directory in a writable chroot cannot redirect the open.
// Returns -1 with errno ENOENT when no procfs is mounted.
static int php_plutobook_reopen(int pinned)
{
	int fds = open("/proc/self/fd", O_PATH | O_DIRECTORY | O_CLOEXEC);
	struct statfs fs;
	if (fds < 0 || fstatfs(fds, &fs) != 0 || fs.f_type != PROC_SUPER_MAGIC) {
		if (fds >= 0) {
			close(fds);
		}
		errno = ENOENT;
		return -1;
	}
	char name[MAX_LENGTH_OF_LONG];
	snprintf(name, sizeof(name), "%d", pinned);
	int reader = openat(fds, name, O_RDONLY | O_NONBLOCK | O_NOCTTY | O_CLOEXEC);
	int error = errno;
	close(fds);
	errno = error;
	return reader;
}

// Inspect the entry through O_PATH first, which never opens a device, FIFO or socket for I/O.
// Then reopen that same inode for reading through procfs, so a replacement is never opened.
// Without procfs, as in an FPM chroot, reopen by name: O_NONBLOCK keeps a FIFO swapped in
// meanwhile from blocking, and the device/inode comparison rejects it before any read.
static php_plutobook_asset_status php_plutobook_open_leaf(int parent, const char *leaf,
                                                          size_t *size, int *reader)
{
	int pinned = openat(parent, leaf, O_PATH | O_NOFOLLOW | O_CLOEXEC);
	if (pinned < 0) {
		return php_plutobook_open_error(errno);
	}
	struct stat expected, actual;
	php_plutobook_asset_status status = fstat(pinned, &expected) == 0
	                                        ? php_plutobook_check_file(&expected)
	                                        : PHP_PLUTOBOOK_ASSET_READ_ERROR;
	if (status == PHP_PLUTOBOOK_ASSET_OK) {
		*reader = php_plutobook_reopen(pinned);
		if (*reader < 0 && errno == ENOENT) {
			*reader =
			    openat(parent, leaf, O_RDONLY | O_NONBLOCK | O_NOFOLLOW | O_NOCTTY | O_CLOEXEC);
		}
	}
	int error = errno;
	close(pinned);
	errno = error;
	if (status != PHP_PLUTOBOOK_ASSET_OK) {
		return status;
	}
	if (*reader < 0) {
		return php_plutobook_open_error(errno);
	}
	if (fstat(*reader, &actual) != 0 || actual.st_dev != expected.st_dev ||
	    actual.st_ino != expected.st_ino) {
		status = PHP_PLUTOBOOK_ASSET_VERIFICATION_FAILED;
	} else {
		status = php_plutobook_check_file(&actual);
	}
	if (status != PHP_PLUTOBOOK_ASSET_OK) {
		close(*reader);
		*reader = -1;
		return status;
	}
	*size = (size_t)actual.st_size;
	return PHP_PLUTOBOOK_ASSET_OK;
}

static php_plutobook_asset_status
php_plutobook_open_file(php_plutobook_document *doc, const char *path, size_t *size, int *reader)
{
	const char *relative = php_plutobook_relative_path(doc->asset_root, path);
	if (!relative || (!*relative && ZSTR_LEN(doc->asset_root) != 1)) {
		return PHP_PLUTOBOOK_ASSET_OUTSIDE_BASE;
	}
	const char *leaf = NULL;
	int parent = php_plutobook_open_parent(doc->asset_dir, relative, &leaf);
	if (parent < 0) {
		return php_plutobook_open_error(errno);
	}
	php_plutobook_asset_status status = php_plutobook_open_leaf(parent, leaf, size, reader);
	close(parent);
	return status;
}
#endif

static plutobook_resource_data_t *php_plutobook_read_asset(php_plutobook_document *doc,
                                                           const char *url,
                                                           php_plutobook_asset_status *status,
                                                           char *detail, size_t detail_size)
{
	char path[MAXPATHLEN];
	*status = php_plutobook_scheme(url);
	if (*status == PHP_PLUTOBOOK_ASSET_NETWORK_DISABLED && doc->allowed_hosts) {
		return php_plutobook_fetch_remote(doc, url, status, detail, detail_size);
	}
	if (*status != PHP_PLUTOBOOK_ASSET_OK) {
		return NULL;
	}
	if (!doc->asset_root) {
		*status = PHP_PLUTOBOOK_ASSET_NO_BASE_URL;
		return NULL;
	}
	*status =
	    php_plutobook_resolve_file(url, doc->virtual_root ? ZSTR_VAL(doc->asset_root) : NULL, path);
	if (*status != PHP_PLUTOBOOK_ASSET_OK) {
		return NULL;
	}
	size_t size = 0;
	int reader = -1;
	*status = php_plutobook_open_file(doc, path, &size, &reader);
	if (*status != PHP_PLUTOBOOK_ASSET_OK) {
		return NULL;
	}
	if (size > php_plutobook_asset_bytes_left(doc)) {
		close(reader);
		snprintf(detail, detail_size, "plutobook.max_total_asset_size reached");
		*status = PHP_PLUTOBOOK_ASSET_TOO_LARGE;
		return NULL;
	}
	// Give PlutoBook ownership of one native buffer. Reading the verified fd
	// keeps descriptor cleanup independent of Zend. malloc(0) may return NULL, which would
	// turn an empty file into a read error.
	char *bytes = malloc(size ? size : 1);
	size_t offset = 0;
	while (bytes && offset < size) {
		ssize_t n = read(reader, bytes + offset, size - offset);
		if (n < 0 && errno == EINTR) {
			continue;
		}
		if (n <= 0) {
			break;
		}
		offset += (size_t)n;
	}
	close(reader);
	plutobook_resource_data_t *result = NULL;
	if (offset == size) {
		// Like a web server, take the type from the URL: a symlink into a content-addressed
		// store can lead to a file without an extension. The resolved file is the fallback.
		char decoded[MAXPATHLEN];
		const char *mime = "";
		if (php_plutobook_decode_file_url(url, decoded) == PHP_PLUTOBOOK_ASSET_OK) {
			mime = php_plutobook_mime_from_path(decoded, strlen(decoded));
		}
		if (!*mime) {
			mime = php_plutobook_mime_from_path(path, strlen(path));
		}
		result = plutobook_resource_data_create_without_copy(bytes, (unsigned int)size, mime, "",
		                                                     free, bytes);
	}
	if (!result) {
		free(bytes);
		*status = PHP_PLUTOBOOK_ASSET_READ_ERROR;
	} else {
		doc->asset_bytes += size;
	}
	return result;
}

void php_plutobook_record_skip(php_plutobook_document *doc, const char *url,
                               php_plutobook_asset_status status, const char *detail)
{
	if (!doc->resource_errors) {
		doc->resource_errors = zend_new_array(0);
	}
	zval entry;
	array_init_size(&entry, 3);
	add_assoc_string(&entry, "url", url);
	add_assoc_string(&entry, "reason", php_plutobook_asset_reasons[status].code);
	add_assoc_string(&entry, "detail",
	                 *detail ? detail : php_plutobook_asset_reasons[status].description);
	zend_hash_next_index_insert(doc->resource_errors, &entry);
}

plutobook_resource_data_t *php_plutobook_fetch_asset(void *closure, const char *url)
{
	php_plutobook_document *doc = closure;
	// Volatile: both are written inside zend_try and read after a possible longjmp.
	plutobook_resource_data_t *volatile resource = NULL;
	volatile php_plutobook_asset_status status = PHP_PLUTOBOOK_ASSET_READ_ERROR;
	char detail[512] = "";
	// After a timeout, skip remaining fetches so the renderer finishes quickly.
	if (!doc->bailed && !EG(exception) && !php_plutobook_timed_out() &&
	    !php_plutobook_out_of_memory()) {
		zend_try
		{
			php_plutobook_asset_status found = PHP_PLUTOBOOK_ASSET_READ_ERROR;
			plutobook_resource_data_t *loaded =
			    php_plutobook_read_asset(doc, url, &found, detail, sizeof(detail));
			if (!loaded) {
				php_plutobook_record_skip(doc, url, found, detail);
			}
			resource = loaded;
			status = found;
		}
		zend_catch
		{
			doc->bailed = true;
		}
		zend_end_try();
	} else if (php_plutobook_timed_out() && !doc->bailed && !EG(exception) &&
	           !php_plutobook_out_of_memory()) {
		// Skipped because the time limit passed during an earlier asset. List it like that one.
		status = PHP_PLUTOBOOK_ASSET_TIMEOUT;
		snprintf(detail, sizeof(detail), "PHP time limit reached");
		zend_try
		{
			php_plutobook_record_skip(doc, url, status, detail);
		}
		zend_catch
		{
			doc->bailed = true;
		}
		zend_end_try();
	}
	if (!resource && (doc->bailed || EG(exception) || php_plutobook_timed_out() ||
	                  php_plutobook_out_of_memory())) {
		doc->interrupted = true;
	}
	if (!resource) {
		// PlutoBook prints this message to stderr; the document keeps the structured record.
		const char *description = php_plutobook_asset_reasons[status].description;
		plutobook_set_error_message("%s, %s%s%s%s: %s", PHP_PLUTOBOOK_ASSET_SKIPPED, description,
		                            *detail ? " (" : "", detail, *detail ? ")" : "", url);
	}
	return resource;
}
