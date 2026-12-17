<div id="news_announce_settings">
    <div class="form-group">
        <label for="news_announce_count_news">Количество новостей (от 1 до 12):</label>
        <input id="news_announce_count_news" type="number" min="1" max="12" name="count_news" value="<?=(int) $params['count_news']?>">
    </div>
    <div class="form-group">
        <label for="news_announce_category_id">Категория:</label>
        <select id="news_announce_category_id" name="category_id">
        <?php foreach ($categories as $category) { ?>
            <option value="<?=(int) $category['id']?>"<?=((int) $category['id'] === (int) $params['category_id'] ? ' selected' : '')?>><?=htmlspecialchars($category['header'], ENT_QUOTES, 'UTF-8')?></option>
        <?php } ?>
        </select>
    </div>
    <div class="form-group form-check">
        <input id="news_announce_show_overview" type="checkbox" name="show_overview"<?=($params['show_overview'] ? ' checked' : '')?>>
        <label for="news_announce_show_overview">Отображать краткую новость</label>
    </div>
    <div class="form-group form-check">
        <input id="news_announce_show_photo" type="checkbox" name="show_photo"<?=($params['show_photo'] ? ' checked' : '')?>>
        <label for="news_announce_show_photo">Отображать фото</label>
    </div>
    <div class="form-group form-check">
        <input id="news_announce_show_all_news_link" type="checkbox" name="show_all_news_link"<?=($params['show_all_news_link'] ? ' checked' : '')?>>
        <label for="news_announce_show_all_news_link">Отображать ссылку на все новости</label>
    </div>
</div>
