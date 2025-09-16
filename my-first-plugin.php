<?php
/*
Plugin Name: my first plugin
Description: learning Wordpress by creating a todo list plugin
Version: 0.1
Author: Zbigniew Wicher
*/

// Defining constants (the name of my table in the database)
global $wpdb;
if ( ! defined( 'FIRSTPLUGIN_TASK_TABLE' ) ) {
    define( 'FIRSTPLUGIN_TASK_TABLE', $wpdb->prefix . "todo_list_items" );
}

// Creating a Task class for later use (edit: might have been unnecessary)
class Task {
    public $id;
    public $user_id;
    public $task_title;
    public $is_completed;

    public function __construct( $id, $user_id, $task_title, $is_completed = 0 ) {
        $this->id = $id;
        $this->user_id = $user_id;
        $this->task_title = $task_title;
        $this->is_completed = $is_completed;
    }
}

// The todo list, main function of the plugin, activated via a shortcode
function firstplugin_todo() {
    // Form with text field, submit button, and an unordered list to display the tasks
    $html = '
    <div id="todo-list">
        <form id="todo-form">
            <input type="text" name="task_title" placeholder="add a new task..." required>
            <input type="submit" value="ok">
        </form>

        <ul id="todo-items">

        </ul>
    </div>
    ';
    return $html;
}
// Linking a fristplug_todo() to a shortcode that can be embeded on a website
add_shortcode('todo-list', 'firstplugin_todo');

// Telling WordPress to load my-first-plugin.js file (the scripts)
function firstplugin_enqueue_scripts() {
    wp_enqueue_script(
        'firstplugin-javascript', // Handle
        plugin_dir_url( __FILE__ ) . 'js/my-first-plugin.js', // Path
        array('jquery'), // Dependencies
        '1.0', // Version
        true // Prevent delay by loading in a footer
    );

    // Making sure my .js file is able to access the data from the form (by creating an object that can be used by the .js file)
    wp_localize_script(
        'firstplugin-javascript',
        'todojs_obj', // The name of javascript object we create
        array( // The data we pass
            'ajax_url' => admin_url( 'admin-ajax.php' ), // Wordpress AJAX URL (Magical?)
            'nonce'    => wp_create_nonce( 'todo_ajax_nonce' ) // A number called once, wordpress security thing, checked for validity
        )
    );
}
add_action( 'wp_enqueue_scripts', 'firstplugin_enqueue_scripts' );

// Telling wordpress to load css style sheets
function firstplugin_enqueue_styles() {
    wp_enqueue_style(
        'firstplugin-style', // Handle
        plugin_dir_url( __FILE__ ) . 'css/my-first-plugin.css', // Path
        array(), // Dependencies
        '1.0', // Version
    );
}
add_action( 'wp_enqueue_scripts', 'firstplugin_enqueue_styles' );

// Server side handler to the javascript code of form submition
function firstplugin_ajax_handle() {
    check_ajax_referer( 'todo_ajax_nonce' ); // Checking if the nonce is correct (Wordpress security)
    
    // Form validation: checking if there is data and if it is not empty string
    if (isset( $_POST['task_title'] ) && !empty( $_POST['task_title'])) {
        $task_title = sanitize_text_field( $_POST['task_title'] ); // Security step, removing potentially harmful input (sanitization)
        $user_id = get_current_user_id();
        // Finally calling the database and recieving the Task object!)
        $newTask = firstplugin_post( $user_id, $task_title );

        if ( $newTask ) {
            wp_send_json_success(array('task' => $newTask)); // Sucess message back to javascript (along with the task object now encoded in JSON)
        } else {
            wp_send_json_error( array('message' => 'failed to insert task') ); // Error message back to javascript
        }
    } else {
        wp_send_json_error( array('message' => 'task title cannot be empty') ); // Error message back to javascript
    }
    wp_die(); // Finishing this particular script
}
// Adding a hook connecting the action from the js data object with the ajax handle function
add_action( 'wp_ajax_firstplugin_add_task', 'firstplugin_ajax_handle' );
add_action( 'wp_ajax_nopriv_firstplugin_add_task', 'firstplugin_ajax_handle' ); // For non loged users

// Function for posting to the database
function firstplugin_post( $user_id, $task_title ) {
    global $wpdb;
    $wpdb->insert(
        FIRSTPLUGIN_TASK_TABLE,
        array(
            'user_id'     => $user_id,
            'task_title'  => $task_title
        ),
        array( // Second array for specification of the data type (%d for integer and %s for string) (weird)
            '%d',
            '%s'
        )
    );

    $new_id = $wpdb->insert_id;
    if ( ! $new_id ) {
        return false; // If something went wrong and there is no new db entry
    }
    // Otherwise returning the new Task object
    return new Task( $new_id, $user_id, $task_title );
} 

// Server side handler for getting tasks
function firstplugin_ajax_get_tasks() {
    check_ajax_referer( 'todo_ajax_nonce' ); // Checking if the nonce is correct (Wordpress security)
    global $wpdb;
    $user_id = get_current_user_id();
    $tasks = $wpdb->get_results( "SELECT * FROM " . FIRSTPLUGIN_TASK_TABLE . " WHERE user_id = $user_id ORDER BY is_completed DESC, id ASC" ); // ASC and DESC reversed, because later I use prepend instead of append for the newest tasks to appear at the top

    if ( $tasks ) {
        wp_send_json_success( array( 'tasks' => $tasks ) ); // Success message back to javascript
    } else {
        wp_send_json_error( array( 'message' => 'no tasks found' ) ); // Error message back to javascript
    }
    wp_die(); // Terminating this particulart process
}
add_action( 'wp_ajax_firstplugin_get_tasks', 'firstplugin_ajax_get_tasks' );
add_action( 'wp_ajax_nopriv_firstplugin_get_tasks', 'firstplugin_ajax_get_tasks' );

// Server side handler for deleting tasks
function firstplugin_ajax_delete_task() {
    check_ajax_referer( 'todo_ajax_nonce' ); // Checking if the nonce is correct (Wordpress security)
    // Data validation: checking if there is task_id and if it is not an empty string
    if (isset( $_POST['task_id'] ) && !empty( $_POST['task_id'])) {
        $task_id = absint( $_POST['task_id'] ); // Making sure that the task_id is an absolute (positive) integer, as well as assigning it to the variable we can use
        // Calling the function that delete task
        $result = firstplugin_delete_task( $task_id );

        if ($result == true) {
            wp_send_json_success(); // Success message back to javascript
        } else {
            wp_send_json_error( array('message' => 'failed to delete task') ); // Error message back to javascript
        }
    } else {
        wp_send_json_error( array('message' => 'invalid task_id') ); // Error message back to javascript
    }
    wp_die(); // As usual, terminating the process
}
add_action( 'wp_ajax_firstplugin_delete_task', 'firstplugin_ajax_delete_task' );
add_action( 'wp_ajax_nopriv_firstplugin_delete_task', 'firstplugin_ajax_delete_task' );

// Function to delete a task from the database
function firstplugin_delete_task( $task_id ) {
    global $wpdb;
    $result = $wpdb->delete(
        FIRSTPLUGIN_TASK_TABLE,
        array( 'id' => $task_id ),
        array( '%d' ) // Specyfing the data type (integer)
    );
    return $result; // Number of affected rows on success (should be one in this case), false on error
}

// Server side handler for toggling completion status
function firstplugin_ajax_toggle_task() {
    check_ajax_referer( 'todo_ajax_nonce' ); // Checking if the nonce is correct (Wordpress security)
    // Data validation: checking if there is task_id and if it is not an empty string
    if (isset($_POST['task_id']) && isset($_POST['is_completed'])) {
        // Making sure that the task_id and is_completed both have an absolute (positive) int value, as well as assigning them to variables
        $task_id = absint( $_POST['task_id'] );
        $is_completed = absint( $_POST['is_completed'] );
        // Calling the function that toogle status
        $result = firstplugin_is_complete_toggle( $task_id, $is_completed );

        if ($result !== false) {
            wp_send_json_success(); // Success message back to javascript
        } else {
            wp_send_json_error( array('message' => 'failed to update task status') ); // Error message back to javascript
        }
    } else {
        wp_send_json_error( array('message' => 'invalid data') ); // Error message back to javascript
    }
    wp_die(); // Just die
}
add_action( 'wp_ajax_firstplugin_toggle_task', 'firstplugin_ajax_toggle_task' );
add_action( 'wp_ajax_nopriv_firstplugin_toggle_task', 'firstplugin_ajax_toggle_task' );

// Function for toggling the completeness of the task in the database
function firstplugin_is_complete_toggle( $task_id, $is_completed = 1) {
    global $wpdb;
    $result = $wpdb->update(
        FIRSTPLUGIN_TASK_TABLE,
        ['is_completed' => $is_completed], // What to update
        ['id' => $task_id], // WHERE clause
        ['%d'], // The format of the update (integer)
        ['%d'] // The format of the where clause (integer)
    );
    return $result;
}

// Setup on plugin activation (creating the database table)
function firstplugin_activate() {
    global $wpdb;
    // Defalut character set and collation for the table
    $charset_collate = $wpdb->get_charset_collate();

    // Creating a new table in the site database for storing items of the to do list (if not exists already)
    $sql = "
        CREATE TABLE IF NOT EXISTS" . FIRSTPLUGIN_TASK_TABLE . "(
        id INT NOT NULL AUTO_INCREMENT,
        user_id BIGINT(20) UNSIGNED NOT NULL,
        task_title TEXT NOT NULL,
        is_completed TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        FOREIGN KEY (user_id) REFERENCES wp_users(ID)
        ) $charset_collate;
    ";

    // Alternatively could be dbDelta($sql), for automatic updates, but seem not to support foreign keys (edit: foreign keys do not seem to be mandatory here)
    $wpdb->query($sql);
}
// Adding a hook to an event of plugin activation in wordpress wp_admin
register_activation_hook(__FILE__, 'firstplugin_activate');
