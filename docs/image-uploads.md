# Car image upload limits

Each request must contain one to five JPEG or PNG files. Laravel accepts up to 5,000 KB per file (5,120,000 bytes). Sellers can submit additional batches for the same car.

| Layer   | Limit                                                        |
| ------- | ------------------------------------------------------------ |
| Laravel | 5 images per request, 5,000 KB per image                     |
| PHP-FPM | 6 MiB per file, 32 MiB per POST, 10 parsed files per request |
| Nginx   | 32 MiB per request body                                      |

Both Docker PHP images load `docker/php/uploads.ini`. The PHP per-file and file-count limits give Laravel room to reject a file just over 5,000 KB or a batch of six otherwise valid files. The 32 MiB body limit includes all files and multipart overhead.

When Nginx rejects a body above 32 MiB, it returns HTTP 413 before PHP or Laravel runs. The response is an HTTP error page and the upload creates no files or image records. Send a smaller batch and check each file against the 5,000 KB limit. A reverse proxy in front of Nginx can return its own HTTP 413 at a lower limit. Verify the effective limit through that proxy before a release.
