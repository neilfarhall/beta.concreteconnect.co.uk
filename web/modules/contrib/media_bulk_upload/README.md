# About

[Media Bulk Upload @ Drupal.org](https://www.drupal.org/project/media_bulk_upload)

Media Bulk Upload enables content editors to upload multiple files at once and automatically creates media entities for each file.
There's an option to use [DropzoneJS](http://www.drupal.org/project/dropzonejs) to quickly upload multiple files.

## Installation
It's recomended to use composer to manage installation and updates. [Read more about extending Drupal here](https://www.drupal.org/docs/extending-drupal/installing-modules)

## Configuration
* Create new media bulk upload form via configuration page `/admin/config/media/media-bulk-config`
* Apply permissions to user roles to allow access to each media bulk upload forms
* Bulk upload forms for users are  page: `/media/bulk-upload`

Note:

* Upload location (temporary) setting may be 'public://', 'temporary://' or 'private://'
**Please consider security implications of setting temporary upload location to 'public://'**

* Maximum file size is currently determined based on the selected media
type with the highest maximum upload size.

* There's an option to select form mode to populate media fields

## Creators
+ Jeffrey Bertoen (@jbertoen) drupal.org/u/jbertoen
+ Marnix van Balgooi (@mirnaxvb) drupal.org/u/mirnaxvb


