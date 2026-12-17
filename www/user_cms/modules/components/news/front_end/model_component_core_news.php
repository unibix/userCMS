<?php
/**
 * Публичная модель новостей. Все запросы — через подготовленные выражения;
 * неопубликованные материалы недоступны из фронтенда.
 */
class model_component_core_news extends model
{
    public function get($id)
    {
        $stmt = $this->dbh->prepare("SELECT * FROM news WHERE id = :id LIMIT 1");
        $stmt->execute(array(':id' => (int) $id));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    }

    public function fetch_childrens($parent_id, $offset, $limit)
    {
        $stmt = $this->dbh->prepare(
            "SELECT * FROM news
             WHERE parent_id = :parent_id AND date_publish < :today
             ORDER BY is_category DESC, date_publish DESC, id DESC
             LIMIT :offset, :limit"
        );
        $stmt->bindValue(':parent_id', (int) $parent_id, PDO::PARAM_INT);
        $stmt->bindValue(':today', time(), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, (int) $offset), PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, (int) $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count_childrens($parent_id)
    {
        $stmt = $this->dbh->prepare(
            "SELECT COUNT(id) AS c FROM news WHERE parent_id = :parent_id AND date_publish < :today"
        );
        $stmt->bindValue(':parent_id', (int) $parent_id, PDO::PARAM_INT);
        $stmt->bindValue(':today', time(), PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? (int) $row['c'] : 0;
    }

    /**
     * Ищет цепочку /news/... по slug-ам. Возвращает найденный элемент
     * и заголовки всех уровней (для хлебных крошек).
     */
    public function find_by_actions($url_actions)
    {
        $actions = array_values(array_map('strval', (array) $url_actions));
        $result = array(
            'item' => false,
            'labels' => array(),
        );
        $count = count($actions);
        if ($count === 0) {
            return $result;
        }

        $parent_id = 0;
        $today = time();
        foreach ($actions as $index => $url) {
            $is_last = ($index === $count - 1);

            // На последнем уровне сначала ищем новость, затем категорию.
            if ($is_last) {
                $stmt = $this->dbh->prepare(
                    "SELECT * FROM news
                     WHERE parent_id = :parent_id AND url = :url AND is_category = 0
                       AND date_publish < :today
                     LIMIT 1"
                );
                $stmt->execute(array(':parent_id' => $parent_id, ':url' => $url, ':today' => $today));
                $article = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($article) {
                    $result['item'] = $article;
                    $result['labels'][] = $article['header'];
                    break;
                }
            }

            $stmt = $this->dbh->prepare(
                "SELECT * FROM news
                 WHERE parent_id = :parent_id AND url = :url AND is_category = 1
                   AND date_publish < :today
                 LIMIT 1"
            );
            $stmt->execute(array(':parent_id' => $parent_id, ':url' => $url, ':today' => $today));
            $category = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$category) {
                $result['item'] = false;
                $result['labels'] = array();
                break;
            }
            $result['labels'][] = $category['header'];
            if ($is_last) {
                $result['item'] = $category;
            } else {
                $parent_id = (int) $category['id'];
            }
        }
        return $result;
    }
}
