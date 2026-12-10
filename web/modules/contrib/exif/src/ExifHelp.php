<?php

namespace Drupal\exif;

use Drupal\Component\Render\HtmlEscapedText;
use Drupal\Core\Url;

/**
 * Class ExifHelp provide content for the Help page.
 *
 * Gives you an overview over the available tags.
 *
 * @package Drupal\exif
 */
class ExifHelp {

  /**
   * Return the content of the page.
   *
   * @return string
   *   HTML content
   */
  public static function content() {
    $taxonomyUrl = Url::fromRoute('entity.taxonomy_vocabulary.collection')
      ->toString();
    $permissionUrl = Url::fromRoute('user.admin_permissions')->toString();

    $output = '';
    $output .= '<h2>' . t('About') . '</h2>';
    $output .= '<p>' . t('The Exif module allows you:') . '</p>';
    $output .= '<ul>';
    $output .= '<li>' . t('extract metadata from an image') . '</li>';
    $output .= '<li>' . t('to classify your images by settings terms in taxonomy vocabulary') . '</li>';
    $output .= '</ul>';
    $output .= '<p>';
    $output .= t('To classify images, you define <em>vocabularies</em> that contain related <em>terms</em>, and then assign the vocabularies to content types. For more information, see the online handbook entry for the <a href="http://drupal.org/handbook/modules/taxonomy/">Taxonomy module</a>.');
    $output .= '</p>';
    $output .= '<h2>' . t('Uses') . '</h2>';
    $output .= '<p>';
    $output .= t('Several step are needed to get metadata information and be able to classify image and associated content');
    $output .= '</p>';
    $output .= '<ul>';
    $output .= '<li>' . t('<a href="#create-vocabulary">Create a vocabulary</a>') . '</li>';
    $output .= '<li>' . t('<a href="#choose-extraction-solution">Choose extraction solution</a>') . '</li>';
    $output .= '<li>' . t('<a href="#create-fields">create content types and fields </a>') . '</li>';
    $output .= '</ul>';
    $output .= '<h4 id="create-vocabulary">' . t('Creating vocabularies') . '</h4>';
    $output .= '<p>';
    $output .= t('Users with sufficient <a href=":permissionUrl">permissions</a> can create <em>vocabularies</em> through the <a href=":taxonomyUrl">Taxonomy page</a>. The page listing the terms provides a drag-and-drop interface for controlling the order of the terms and sub-terms within a vocabulary, in a hierarchical fashion.', [
      ':permissionUrl' => $permissionUrl,
      ':taxonomyUrl' => $taxonomyUrl,
    ]);
    $output .= t('This module will automatically create in the chosen vocabulary (by default "Photographs metadata"), the following structure:');
    $output .= '</p>';
    $output .= '<ul>';
    $output .= '<li>' . t("<em>vocabulary</em>: Photographs metadata") . '</li>';
    $output .= '<li>' . t('<em>term</em>: iptc') . '</li>';
    $output .= '<li>' . t('<em>sub-term</em>: keywords') . '</li>';
    $output .= '<li>' . t('<em>ursub-term</em>: Paris') . '</li>';
    $output .= '<li>' . t('<em>sub-term</em>: Friends') . '</li>';
    $output .= '</ul>';
    $output .= '<ul>';
    $output .= '<li>' . t('<em>sub-term</em>: caption') . '</li>';
    $output .= '<li>' . t('<em>sub-term</em>: Le louvre') . '</li>';
    $output .= '</ul>';
    $output .= '<ul>';
    $output .= '<li>' . t('<em>term</em>: exif') . '</li>';
    $output .= '<li>' . t('<em>sub-term</em>: model') . '</li>';
    $output .= '<li>' . t('<em>sub-term</em>: KINON DE800') . '</li>';
    $output .= '</ul>';
    $output .= '<ul>';
    $output .= '<li>' . t('<em>sub-term</em>: isospeedratings') . '</li>';
    $output .= '<li>' . t('<em>sub-term</em>: 200') . '</li>';
    $output .= '</ul>';
    $output .= '<h4 id="choose-extraction-solution">' . t('Choose the solution to extract metadata') . '</h4>';
    $output .= '<p>';
    $output .= t('Several solution are now implemented to extract metadata from image:');
    $output .= '</p>';
    $output .= '<ul>';
    $output .= '<li>' . t('<span>The PHP extension</span> is the "standard" solution. Advantages are simplicity to install and compatibility with all PHP supported platforms. Drawback is a lower support of metadata information.') . '</li>';
    $output .= '<li>' . t('<span>The simple exiftool</span> is an "intermediate" solution. Main advantage is exiftool better metadata support. Drawbacks are some non supported platforms and a slowest solution.') . '</li>';
    $output .= '</ul>';
    $output .= '<h4 id="create-fields">' . t('Creating fields to store metadata information') . '</h4>';
    $output .= '<p>';
    $output .= t('To get metadata information of an image, you have to choose on which node type the extraction should be made.');
    $output .= t('You also have to create fields with specific names using the Field UI.') . '</p>';
    $output .= t('The type of the field can be:');
    $output .= '</p>';
    $output .= '<ul>';
    $output .= '<li>' . t('<em>text field</em>: extract information and put it in the text field.') . '</li>';
    $output .= '<li>' . t('<em>Date field</em>: extract information and put it in the date field.') . '</li>';
    $output .= '<li>' . t('<em>Term reference field</em>: extract information, create terms and sub-terms if needed and put it in the field.') . '</li>';
    $output .= '</ul>';
    $output .= '<p>' . t('Please, if you want to use term reference field, ensure:') . '</p>';
    $output .= '<ul>';
    $output .= '<li>' . t('You choose the autocompletion widget and') . '</li>';
    $output .= '<li>' . t('The chosen Vocabulary exists (see previous section <a href="#create-vocabulary">Creating vocabularies</a>)</li>') . '</li>';
    $output .= '</ul>';
    $output .= '<p>';
    $output .= '<b>' . t('Important!') . '</b>';
    $output .= t('Note for IPTC and EXIF fields that have several values (like field IPTC "keywords" as an example), if you want to get all the values, do not forget to configure the field to use unlimited number of values (by default, set to 1).');
    $output .= '</p>';
    $rows = [];

    $fullmetadata = ExifHelper::allMetaData();
    if (is_array($fullmetadata) && count($fullmetadata) > 0) {
      $exif = ExifFactory::getExifInterface();
      foreach ($fullmetadata as $section => $section_data) {
        $rows[] = [
          'data' => [$section, ''],
          'class' => ['tag_type'],
        ];
        foreach ($section_data as $key => $value) {
          if ($value != NULL && $value != '' && !$exif->startswith($key, 'undefinedtag')) {
            $resultTag = "";
            if (is_array($value)) {
              foreach ($value as $innerkey => $innervalue) {
                if (($innerkey + 1) != count($value)) {
                  $resultTag .= $innervalue . "; ";
                }
                else {
                  $resultTag .= $innervalue;
                }
              }
            }
            else {
              $resultTag = new HtmlEscapedText($value);
            }
            $rows[] = [
              'data' => [
                "field_" . $section . "_" . $key,
                $resultTag,
              ],
              'class' => ['tag'],
            ];
          }
        }
      }
      $output .= '<div class="sample-image">';
      $output .= '<h3 class="sample-image">';
      $output .= t('Example of field name and the metadata extracted');
      $output .= '</h3>';
      $output .= '<img class="sample-image" src="' . ExifHelper::sampleImageUrl() . '"/>';
      $output .= '</div>';
      $output .= '<table>';
      $output .= '  <thead>';
      $output .= '    <tr><th>key</th><th>value</th></tr>';
      $output .= '  </thead>';
      $output .= '  <tbody';
      foreach ($rows as $row) {
        $output .= '    <tr class="' . $row['class'][0] . '"><td>' . $row['data'][0] . '</td><td>' . $row['data'][1] . '</td></tr>';
      }
      $output .= '  </tbody>';
      $output .= '</table>';
      $output .= '</div>';
    }
    return $output;
  }

}
