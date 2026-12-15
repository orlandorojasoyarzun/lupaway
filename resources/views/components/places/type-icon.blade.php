@props(['type'])

{{-- The drawing of a type, from the file that the pin of the map uses. It is a file of the project, checked by
     tests/Feature/Map/PlaceIconsTest.php, so it is put in as it is; it is a picture and says nothing, because the name beside it does. --}}
{!! preg_replace('/^<svg\b/', '<svg aria-hidden="true" focusable="false" '.$attributes->toHtml(), trim(file_get_contents(resource_path('icons/places/'.$type->value.'.svg'))), 1) !!}
