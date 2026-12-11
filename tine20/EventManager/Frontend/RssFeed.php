<?php

declare(strict_types=1);

/*
 * tine Groupware
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.wulff@metaways.de>
 *
 */

use Aschmelyun\BasicFeeds\Feed;

class EventManager_Frontend_RssFeed
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Frontend_RssFeed> */
    use Tinebase_Controller_SingletonTrait;

    public function publicApiGetRssFeed()
    {
        $assertAclUsage = EventManager_Controller_Event::getInstance()->assertPublicUsage();
        // the locations of the events are contacts
        $assertAddressbookAclUsage = Addressbook_Controller_Contact::getInstance()->assertPublicUsage();
        try {
            $feed = $this->createRssWithGenerator();
            $xml = $feed->asRss();
            $response = new \Laminas\Diactoros\Response\XmlResponse($xml);
        } catch (Tinebase_Exception_NotFound $tenf) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $tenf);
            }
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $terna);
            }
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $e);
            }
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAddressbookAclUsage();
            $assertAclUsage();
        }
        return $response;
    }

    protected function createRssWithGenerator()
    {
        $translate = Tinebase_Translation::getTranslation('EventManager');
        $feed = Feed::create([
            'authors' => 'Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)',
            'title' => $translate->_('Event Manager | RSS'),
            'description' => $translate->_('All Events in Event Manager'),
            'link' => Tinebase_Core::getUrl() . '/EventManager/events/rss',
            'language' => 'de-DE',
            'pudDate' => Tinebase_DateTime::today(),
        ]);

        // only active events, like the public event list (EventManager_Controller_Event::publicApiEvents())
        $events = EventManager_Controller_Event::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
                ['field' => EventManager_Model_Event::FLD_STATUS, 'operator' => 'equals', 'value' => '1'],
            ])
        );

        $imagesMetadata = EventManager_Controller_ImageMetadata::getInstance()->search();
        foreach ($imagesMetadata as $image) {
            $image->image_vfs = EventManager_Controller_ImageMetadata::getImageUrl(
                EventManager_Config::APP_NAME,
                $image->node_id,
                -1,
                -1
            );
        }

        $ab_controller = Addressbook_Controller_Contact::getInstance();
        foreach ($events as $event) {
            Tinebase_CustomField::getInstance()->resolveRecordCustomFields($event);
            $converter = Tinebase_Convert_Factory::factory($event);
            $event = $converter->fromTine20Model($event);

            $localizationFields = ['name', 'subheading', 'description'];
            foreach ($localizationFields as $localizationField) {
                if (empty($event[$localizationField])) {
                    $event[$localizationField] = null;
                }
                if (!empty($event[$localizationField]) && is_array($event[$localizationField])) {
                    foreach ($event[$localizationField] as $field) {
                        if ($field['language'] === 'de') {
                            $event[$localizationField] = $field['text'];
                        }
                    }
                }
            }

            $title = $event['name'];
            $description = $event['description'] ?? '';

            if (!empty($event['location'])) {
                $locationRecord = $event['location'];
            } else {
                try {
                    $locationRecord = $ab_controller->get($event['location_record']);
                    $locationRecord = implode(', ', array_filter([
                        $locationRecord['n_fileas'] ?? '',
                        trim(
                            ($locationRecord['adr_one_street'] ?? '') . ' ' . ($locationRecord['adr_one_street2'] ?? '')
                        ),
                        trim(
                            (
                                $locationRecord['adr_one_postalcode'] ?? '')
                            . ' ' . ($locationRecord['adr_one_locality'] ?? ''
                            )
                        )
                    ]));
                } catch (Tinebase_Exception_NotFound $tenf) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                        Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                            . ' Location (ID: ' . $event['location'] . ') of task ' . $event['id'] . ' not found!');
                    }
                    continue;
                }
            }

            $start = $event['start'];
            $end = $event['end'];
            $type = EventManager_Config::getInstance()
                ->get(EventManager_Config::EVENT_TYPE)->records->getById($event['type'])->value;
            $type = $translate->_($type);
            $status = EventManager_Config::getInstance()
                ->get(EventManager_Config::EVENT_STATUS)->records->getById($event['status'])->value;
            $status = $translate->_($status);
            $fee = $event['fee'];
            // places are not necessary for now:
            /*$total_places = $event['total_places'];
            $booked_places = $event['booked_places'];
            $available_places = $event['available_places'];*/
            $registration_possible_until = $event['registration_possible_until'];
            $last_modified_time = $event['last_modified_time'] ?? $event['creation_time'];
            $event_id = $event['id'];
            $tags = $event['tags'];
            $categories = [];
            if (count($tags) > 0) {
                foreach ($tags as $tag) {
                    $categories[] = $tag['name'];
                }
            }
            $images = [];
            if ($imagesMetadata) {
                foreach ($imagesMetadata as $image) {
                    if ($image->event === $event_id) {
                        $images[] = Tinebase_Core::getUrl() . '/' . $image->image_vfs;
                    }
                }
            }

            $url = Tinebase_Core::getUrl() . '/EventManager/view/event/' . $event_id;

            $feed->entry([
                'title' => $title,
                'description' => $description,
                'start' => $start,
                'end' => $end,
                'location' => $locationRecord,
                'type' => $type,
                'status' => $status,
                'fee' => $fee,
                'registration_possible_until' => $registration_possible_until,
                'pubDate' => $last_modified_time,
                'link' => $url,
                'categories' => $categories,
                'images' => $images,
            ]);
        }
        return $feed;
    }
}
